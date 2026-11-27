<?php
/**
 * Приёмник форм сайта marketing-ai-pk.ru — версия 2.3 (по ревью: rate-limit
 * декодирует счётчик в PHP-массивы, поля защищены от не-скаляров, MIME сравнивается
 * точно, fileperms() проверяется, Unicode-валидация через \p{L}\p{N}).
 *
 * Архитектура (первичный сбор по ст. 18 ФЗ-152):
 *  1) отсечь ботов: Origin-allowlist, honeypot, rate-limit, лимит размера тела;
 *  2) гарантировать каталог первичного хранения ТОЛЬКО вне DOCUMENT_ROOT
 *     (realpath-сверка, права 0700); при невозможности гарантировать — отказ;
 *  3) валидировать (строгое согласие, обязательные поля), записать JSONL вне webroot;
 *  4) уведомить оператора по e-mail (отказ mail() фиксируется, заявка не теряется).
 *
 * Деплой: public_html/api/leads-receiver.php домена pavelkarikoff.ru (Timeweb, DF РФ).
 * Формы отправляются с www.marketing-ai-pk.ru — оба домена в схеме задействованы осознанно.
 *
 * Требование к окружению: PHP >= 8.1 (never, str_contains/str_starts_with).
 */

date_default_timezone_set('Europe/Moscow');
mb_internal_encoding('UTF-8');

const MAIL_TO         = 'pkarikov@yandex.ru';
const MAIL_FROM       = 'no-reply@pavelkarikoff.ru';
const MAIL_SUBJECT    = 'Заявка с сайта marketing-ai-pk.ru';
const CONSENT_VERSION = 'v2-2026-11-22'; // версия текста согласия, показанного в форме (v2 = схема Timeweb-приёмника)

const MAX_BODY_BYTES  = 32768; // лимит тела запроса (32 КБ)

// Production allowlist. Localhost в production не используется:
// dev-источники подключаются отдельным переключателем только на период тестирования.
const ALLOWED_ORIGINS = [
    'https://www.marketing-ai-pk.ru',
    'https://marketing-ai-pk.ru',
];
const ENABLE_DEV_ORIGINS = false;              // dev-источники отключены перед загрузкой на Timeweb
const DEV_EXTRA_ORIGINS  = ['http://localhost:8090'];

// ---------- Базовые ответы ----------

function respond(bool $ok, string $message, int $code = 200): never {
    http_response_code($code);
    echo json_encode(['success' => $ok, 'message' => $message]);
    exit;
}

/** Отказ по хранилищу/инфраструктуре: причина — только в error_log, клиенту generic-текст. */
function respond_storage(string $logReason): never {
    error_log('leads-receiver: ' . $logReason);
    respond(false, 'Приём обращений временно недоступен. Напишите напрямую на pkarikov@yandex.ru.');
}

/** Разрешённые источники: production + dev (если включён). */
function allowed_origins(): array {
    $list = ALLOWED_ORIGINS;
    if (ENABLE_DEV_ORIGINS) {
        $list = array_merge($list, DEV_EXTRA_ORIGINS);
    }
    return $list;
}

function cors_headers(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && in_array($origin, allowed_origins(), true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}

cors_headers();
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(false, 'Метод не поддерживается', 405);
}

// Origin для POST проверяется явно: без Origin или с неразрешённым — отказ (403).
// Это не авторизация (не останавливает не-браузерные запросы), но отсекает часть
// нежелательных браузерных обращений.
$originHeader = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
if ($originHeader === '' || !in_array($originHeader, allowed_origins(), true)) {
    respond(false, 'Недопустимый источник запроса', 403);
}

// ---------- Лимит тела запроса ----------

$contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > MAX_BODY_BYTES) {
    respond(false, 'Превышен допустимый размер запроса', 413);
}
// Ограниченное чтение потока: максимум MAX_BODY_BYTES + 1 (для выявления превышения)
$raw = file_get_contents('php://input', false, null, 0, MAX_BODY_BYTES + 1);
if ($raw === false) {
    respond_storage('не удалось прочитать тело запроса');
}
if (strlen($raw) > MAX_BODY_BYTES) {
    respond(false, 'Превышен допустимый размер запроса', 413);
}

// ---------- Разбор входных данных: строго по Content-Type ----------

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
// Точный MIME: всё до первого ";", в нижнем регистре — без «свободных» вхождений
$mime = strtolower(trim(explode(';', $contentType, 2)[0]));
if ($mime === 'application/json') {
    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        respond(false, 'Некорректный формат запроса', 400);
    }
    $data = $decoded;
} elseif ($mime === 'multipart/form-data' || $mime === 'application/x-www-form-urlencoded') {
    $data = $_POST;
} else {
    respond(false, 'Неподдерживаемый формат запроса', 415);
}

/** Однострочная санитизация: только скалярные значения, без тегов, NUL и переносов. */
$cleanLine = static function (string $key, int $maxLen): string {
    $rawVal = $GLOBALS['data'][$key] ?? '';
    if (!is_scalar($rawVal)) { return ''; } // массивы (name[]=…) и прочее — игнорируем
    $v = trim((string)$rawVal);
    $v = str_replace(["\0"], '', $v);
    $v = strip_tags($v);
    $v = preg_replace('/[\r\n\x00]+/u', ' ', $v);
    return mb_substr(trim($v), 0, $maxLen);
};

/** Многострочный текст обращения: только скалярные значения, без тегов и NUL; переносы
 *  сохраняются — поле используется только в JSONL (JSON экранирует) и теле письма. */
$cleanText = static function (string $key, int $maxLen): string {
    $rawVal = $GLOBALS['data'][$key] ?? '';
    if (!is_scalar($rawVal)) { return ''; }
    $v = trim((string)$rawVal);
    $v = str_replace(["\0"], '', $v);
    return mb_substr(strip_tags($v), 0, $maxLen);
};

$subject = $cleanLine('subject', 150) ?: 'Обращение с сайта marketing-ai-pk.ru';
$page    = $cleanLine('page', 200);
$botcheckRaw = $data['botcheck'] ?? '';
$botcheck = trim(is_scalar($botcheckRaw) ? (string)$botcheckRaw : '');

$ip = trim(substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45));
$ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);

// ---------- Отсечение ботов: honeypot ----------

if ($botcheck !== '') {
    // honeypot заполнен — бот. Отвечаем «успешно» и ничего не делаем.
    respond(true, 'ok');
}

// ---------- Каталог первичного хранения: realpath-сверка, права 0700, без fallback ----------

$LEADS_DIR = dirname(__DIR__, 2) . '/leads-data';
if (!is_dir($LEADS_DIR) && !@mkdir($LEADS_DIR, 0700, true)) {
    respond_storage('не удалось создать каталог данных');
}
$leadReal = realpath($LEADS_DIR);
if ($leadReal === false || !is_dir($leadReal)) {
    respond_storage('не удалось подтвердить каталог данных');
}
// Публичный корень: пустой или нечитаемый — продолжать нельзя
$docRaw = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
if ($docRaw === '') {
    respond_storage('не удалось определить публичный корень сайта');
}
$docReal = realpath($docRaw);
if ($docReal === false) {
    respond_storage('не удалось подтвердить публичный корень сайта');
}
// Сравнение канонических путей с учётом границы каталогов
if ($leadReal === $docReal || str_starts_with($leadReal, $docReal . '/')) {
    respond_storage('каталог данных оказался внутри публичного корня');
}
if (!is_writable($leadReal)) {
    respond_storage('каталог данных недоступен для записи');
}
// Права: только владелец (0700). fileperms() может вернуть false — тогда отказ.
$perms = fileperms($leadReal);
if ($perms === false) {
    respond_storage('не удалось прочитать права каталога данных');
}
$mode = $perms & 0777;
if (($mode & 0077) !== 0) {
    if (!@chmod($leadReal, 0700)) {
        respond_storage('не удалось выставить права каталога данных');
    }
    $perms = fileperms($leadReal);
    if ($perms === false) {
        respond_storage('не удалось перепроверить права каталога данных');
    }
    $mode = $perms & 0777;
    if (($mode & 0077) !== 0) {
        respond_storage('недопустимые права на каталог данных');
    }
}

// ---------- Rate-limit: атомарно под flock, ДО валидации (защищает сам обработчик) ----------

$rateFile = $leadReal . '/.rate.json';
$now = time();
$fh = @fopen($rateFile, 'c+');
if ($fh === false) {
    respond_storage('не удалось открыть счётчик лимитов');
}
if (!flock($fh, LOCK_EX)) {
    fclose($fh);
    respond_storage('не удалось заблокировать счётчик лимитов');
}
// ВАЖНО: второй аргумент true — элементы JSON-массива должны приходить PHP-массивами,
// а не stdClass (иначе фильтр is_array() отбрасывает всё и лимит не срабатывает)
$rateRaw = json_decode((string)stream_get_contents($fh), true);
$rate = is_array($rateRaw) ? $rateRaw : [];
// Элементы файла счётчика фильтруем без строгой типизации параметра: файл может быть повреждён
$recent = [];
foreach ($rate as $item) {
    if (is_array($item)
        && isset($item['t'], $item['ip'])
        && is_int($item['t']) && is_string($item['ip'])
        && $item['t'] > $now - 60) {
        $recent[] = ['t' => $item['t'], 'ip' => $item['ip']];
    }
}
$sameIpCount = count(array_filter($recent, static fn(array $t): bool => $t['ip'] === $ip));
if ($sameIpCount >= 10) {
    flock($fh, LOCK_UN);
    fclose($fh);
    respond(false, 'Слишком много обращений с одного адреса. Попробуйте позже.', 429);
}
$recent[] = ['t' => $now, 'ip' => $ip];
$rateJson = json_encode($recent);
if ($rateJson === false) {
    $rateJson = '[]';
}
$truncated = ftruncate($fh, 0);
$rewound = rewind($fh);
if ($truncated !== true || $rewound !== true) {
    flock($fh, LOCK_UN);
    fclose($fh);
    respond_storage('не удалось подготовить счётчик лимитов к записи');
}
$wroteBytes = fwrite($fh, $rateJson);
$flushed = fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);
if ($wroteBytes === false || $wroteBytes !== strlen($rateJson) || $flushed !== true) {
    respond_storage('не удалось корректно обновить счётчик лимитов');
}
// Файл счётчика: только владелец (0600), сбой прав — отказ
if (!@chmod($rateFile, 0600)) {
    respond_storage('недопустимые права файла лимитов');
}

// ---------- Валидация: строгое согласие и обязательные поля ----------

// Согласие принимаем ТОЛЬКО в значениях, которые реально отправляет форма
// (checkbox без value -> "on"); в JSON-варианте — true / 1 / "1"
$consentValue = $data['consent'] ?? null;
$consent = ($consentValue === true || $consentValue === 1 || $consentValue === '1' || $consentValue === 'on');
if (!$consent) {
    respond(false, 'Отсутствует согласие на обработку персональных данных.');
}

$name    = $cleanLine('name', 100);
$contact = $cleanLine('contact', 160);
$company = $cleanLine('company', 200);
$task    = $cleanText('task', 2000);

$required = ['Имя' => $name, 'Контакт' => $contact, 'О задаче' => $task];
foreach ($required as $label => $value) {
    if ($value === '') {
        respond(false, 'Заполните обязательные поля.');
    }
    // Unicode-буквы/цифры: \p{L}\p{N} покрывает «ё», диакритику и прочие алфавиты
    if (preg_match('/[\p{L}\p{N}]/u', $value) !== 1) {
        respond(false, 'В поле «' . $label . '» нет содержательных символов.');
    }
}
if (mb_strlen($contact) < 5) {
    respond(false, 'Укажите телефон, Telegram или e-mail.');
}

// ---------- Первичная запись: JSONL вне webroot ----------

$leadFile = $leadReal . '/leads-' . date('Y-m') . '.jsonl';
$record = [
    'id'              => date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 8),
    'created_at'      => date('c'),
    'subject'         => $subject,
    'page'            => $page,
    'name'            => $name,
    'contact'         => $contact,
    'company'         => $company,
    'task'            => $task,
    'consent_version' => CONSENT_VERSION,
    'consent_given'   => true,
    'ip'              => $ip,
    'ua'              => $ua,
];

// json_encode может вернуть false (битая UTF-8) — тогда НЕ записываем пустую строку
$leadJson = json_encode($record, JSON_UNESCAPED_UNICODE);
if ($leadJson === false || $leadJson === '') {
    respond(false, 'Не удалось подготовить обращение к сохранению. Напишите напрямую на pkarikov@yandex.ru.');
}
$leadJson .= "\n";
$wroteLead = @file_put_contents($leadFile, $leadJson, FILE_APPEND | LOCK_EX);
if ($wroteLead === false || $wroteLead !== strlen($leadJson)) {
    respond_storage('не удалось записать обращение (или записана не полностью)');
}
// Чтение посторонними недопустимо: каталог 0700 отсекает доступ, файл — 0600
if (!@chmod($leadFile, 0600)) {
    error_log('leads-receiver: chmod файла записи не удался');
}

// ---------- Уведомление оператору ----------

$mailBody = "Новое обращение с сайта marketing-ai-pk.ru\n\n"
    . "Форма: {$subject}\nСтраница: {$page}\n\n"
    . "Имя: {$name}\nКонтакт: {$contact}\n"
    . ($company !== '' ? "Компания: {$company}\n" : '')
    . "\nО задаче:\n{$task}\n\n"
    . "Согласие: " . CONSENT_VERSION . " (записано)\n"
    . "Время: " . date('d.m.Y H:i') . " (МСК)\n";

// Subject идёт в заголовок: кодировка base64 исключает CR/LF структурно
$encodedSubject = '=?UTF-8?B?' . base64_encode(MAIL_SUBJECT . ': ' . $subject) . '?=';
$headers = implode("\r\n", [
    'From: ' . MAIL_FROM,
    'Content-Type: text/plain; charset=UTF-8',
    'MIME-Version: 1.0',
]);

// Отказ отправки фиксируем фактом — без персональных данных
$mailSent = @mail(MAIL_TO, $encodedSubject, $mailBody, $headers, '-fno-reply@pavelkarikoff.ru');
if ($mailSent !== true) {
    error_log('leads-receiver: письмо не отправлено (заявка сохранена в JSONL)');
}

respond(true, 'Обращение принято. Ответ направим на указанный контакт.');
