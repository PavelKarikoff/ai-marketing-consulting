<?php
/**
 * Приёмник форм сайта marketing-ai-pk.ru — версия 2 (после ревью).
 *
 * Архитектура (локализация первичного сбора по ст. 18 ФЗ-152):
 *  1) принять обращение, отсечь ботов (honeypot, rate-limit), валидировать;
 *  2) сделать ПЕРВИЧНУЮ ЗАПИСЬ в JSONL на файловой системе хостинга в РФ,
 *     вне публичного корня; при невозможности гарантировать каталог/права — отказ,
 *     НИКАКИХ fallback-каталогов внутри webroot;
 *  3) отправить уведомление оператору на e-mail (отказ mail() не теряет заявку).
 *
 * Деплой: файл размещается в public_html/api/leads-receiver.php домена
 * pavelkarikoff.ru (Timeweb, дата-центр РФ). Формы отправляются с сайта
 * www.marketing-ai-pk.ru — оба домена в схеме задействованы осознанно.
 */

date_default_timezone_set('Europe/Moscow');
mb_internal_encoding('UTF-8');

const MAIL_TO         = 'pkarikov@yandex.ru';
const MAIL_FROM       = 'no-reply@pavelkarikoff.ru';
const MAIL_SUBJECT    = 'Заявка с сайта marketing-ai-pk.ru';
const CONSENT_VERSION = 'v1-2026-11-21'; // версия текста согласия, показанного в форме

// Домены-источники форм. CORS ни в каком виде не является авторизацией:
// строгая проверка Origin отсекает случайные запросы, авторизационно работают
// honeypot + rate-limit + обязательное согласие.
const ALLOWED_ORIGINS = [
    'https://www.marketing-ai-pk.ru',
    'https://marketing-ai-pk.ru',
    'http://localhost:8090', // dev-сборка нового сайта
];

// ---------- Базовые ответы ----------

function respond(bool $ok, string $message, int $code = 200): never {
    http_response_code($code);
    echo json_encode(['success' => $ok, 'message' => $message]);
    exit;
}

/** Отказ по хранилищу: без деталей о путях клиенту, путь — только в error_log. */
function respond_storage(string $logReason): never {
    error_log('leads-receiver: storage ' . $logReason);
    respond(false, 'Приём обращений временно недоступен. Напишите напрямую на pkarikov@yandex.ru.');
}

function cors_headers(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && in_array($origin, ALLOWED_ORIGINS, true)) {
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

// ---------- Входные данные (multipart или JSON) ----------

$raw    = file_get_contents('php://input') ?: '';
$isJson = (($_SERVER['CONTENT_TYPE'] ?? '') !== '' && str_contains($_SERVER['CONTENT_TYPE'], 'application/json'));
$data   = $isJson ? (json_decode($raw, true) ?: []) : $_POST;

/** Однострочная санитизация: без тегов, NUL и переносов, с лимитом длины — для полей-строк. */
$cleanLine = static function (string $key, int $maxLen): string {
    $v = trim((string)($GLOBALS['data'][$key] ?? ''));
    $v = str_replace(["\0"], '', $v);
    $v = strip_tags($v);
    $v = preg_replace('/[\r\n\x00]+/u', ' ', $v);
    return mb_substr(trim($v), 0, $maxLen);
};

/** Многострочный текст обращения: без тегов и NUL; переносы сохраняются —
 *  поле используется только в JSONL (JSON экранирует) и в теле письма, не в заголовках. */
$cleanText = static function (string $key, int $maxLen): string {
    $v = trim((string)($GLOBALS['data'][$key] ?? ''));
    $v = str_replace(["\0"], '', $v);
    return mb_substr(strip_tags($v), 0, $maxLen);
};

$name     = $cleanLine('name', 100);
$contact  = $cleanLine('contact', 160);
$company  = $cleanLine('company', 200);
$task     = $cleanText('task', 2000);
$subject  = $cleanLine('subject', 150) ?: 'Обращение с сайта marketing-ai-pk.ru';
$page     = $cleanLine('page', 200);
$consent  = (bool)($data['consent'] ?? false);
$botcheck = trim((string)($data['botcheck'] ?? ''));

// IP: по умолчанию только REMOTE_ADDR. Заголовки прокси (X-Forwarded-For и др.)
// не доверяем: на shared-хостинге не гарантировано доверенное прокси, клиент их подделывает.
$ip = trim(substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45));
$ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);

// ---------- Отсечение ботов ----------

if ($botcheck !== '') {
    // honeypot заполнен — бот. Отвечаем «успешно» и ничего не делаем.
    respond(true, 'ok');
}

// ---------- Валидация ----------

if (!$consent) {
    respond(false, 'Отсутствует согласие на обработку персональных данных.');
}
$required = ['Имя' => $name, 'Контакт' => $contact, 'О задаче' => $task];
foreach ($required as $label => $value) {
    if ($value === '') {
        respond(false, 'Заполните обязательные поля.');
    }
    if (preg_match('/[a-zA-Zа-яА-Я0-9]/u', $value) !== 1) {
        respond(false, 'В поле «' . $label . '» нет содержательных символов.');
    }
}
// Контакт: минимальная длина, содержательность уже проверена выше
if (mb_strlen($contact) < 5) {
    respond(false, 'Укажите телефон, Telegram или e-mail.');
}

// ---------- Каталог первичного хранения: только вне webroot, без fallback ----------

$LEADS_DIR = dirname(__DIR__, 2) . '/leads-data';
// Жёсткая гарантия: каталог данных не внутри DOCUMENT_ROOT (при любой структуре хостинга)
$docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
if ($docRoot !== '' && str_starts_with($LEADS_DIR, $docRoot)) {
    respond_storage('каталог данных оказался внутри публичного корня');
}
if (!is_dir($LEADS_DIR) && !@mkdir($LEADS_DIR, 0740, true) && !is_dir($LEADS_DIR)) {
    respond_storage('не удалось создать каталог данных');
}
if (!is_dir($LEADS_DIR) || !is_writable($LEADS_DIR)) {
    respond_storage('каталог данных недоступен для записи');
}
// Фактические права: без доступа "others"; если выставлены иначе — пробуем выставить
$mode = fileperms($LEADS_DIR) & 0777;
if (($mode & 0077) !== 0) {
    @chmod($LEADS_DIR, 0740);
    $mode = fileperms($LEADS_DIR) & 0777;
    if (($mode & 0077) !== 0) {
        respond_storage('недопустимые права на каталог данных');
    }
}

// ---------- Rate-limit: атомарное обновление счётчика под flock ----------

$rateFile = $LEADS_DIR . '/.rate.json';
$now = time();
$rateOk = true;
$fh = @fopen($rateFile, 'c+');
if ($fh === false) {
    respond_storage('не удалось открыть счётчик лимитов');
}
if (!flock($fh, LOCK_EX)) {
    fclose($fh);
    respond_storage('не удалось заблокировать счётчик лимитов');
}
$rate = json_decode((string)stream_get_contents($fh), true) ?: [];
if (!is_array($rate)) { $rate = []; }
$rate = array_values(array_filter($rate, static fn(array $t): bool => is_array($t) && ($t['t'] ?? 0) > $now - 60));
$sameIpCount = count(array_filter($rate, static fn(array $t): bool => ($t['ip'] ?? '') === $ip));
if ($sameIpCount >= 10) {
    flock($fh, LOCK_UN);
    fclose($fh);
    respond(false, 'Слишком много обращений с одного адреса. Попробуйте позже.', 429);
}
$rate[] = ['t' => $now, 'ip' => $ip];
$rateJson = json_encode($rate) ?: '[]';
ftruncate($fh, 0);
rewind($fh);
$wrote = fwrite($fh, $rateJson);
$flushed = fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);
if ($wrote === false || $flushed === false) {
    respond_storage('не удалось обновить счётчик лимитов');
}

// ---------- Первичная запись: JSONL вне webroot ----------

$leadFile = $LEADS_DIR . '/leads-' . date('Y-m') . '.jsonl';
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

$leadJson = json_encode($record, JSON_UNESCAPED_UNICODE) . "\n";
$locked = @file_put_contents($leadFile, $leadJson, FILE_APPEND | LOCK_EX);
if ($locked === false || $locked !== strlen($leadJson)) {
    // частичная запись возможна только при сбое диска — обращение не теряется молча
    respond_storage('не удалось записать обращение (или записана не полностью)');
}
// Чтение посторонними недопустимо. Каталог 0740 уже отсекает доступ (нет x-бита),
// chmod файла — второй рубеж; сбой фиксируем в лог, приём не отменяем.
if (!@chmod($leadFile, 0640)) {
    error_log('leads-receiver: chmod записи не удался');
}

// ---------- Уведомление оператору ----------

$mailBody = "Новое обращение с сайта marketing-ai-pk.ru\n\n"
    . "Форма: {$subject}\nСтраница: {$page}\n\n"
    . "Имя: {$name}\nКонтакт: {$contact}\n"
    . ($company !== '' ? "Компания: {$company}\n" : '')
    . "\nО задаче:\n{$task}\n\n"
    . "Согласие: " . CONSENT_VERSION . " (записано)\n"
    . "Время: " . date('d.m.Y H:i') . " (МСК)\n";

// Subject идёт в заголовок: кодируем base64 — CR/LF и инъекция исключены структурой
$encodedSubject = '=?UTF-8?B?' . base64_encode(MAIL_SUBJECT . ': ' . $subject) . '?=';
$headers = implode("\r\n", [
    'From: ' . MAIL_FROM,
    'Content-Type: text/plain; charset=UTF-8',
    'MIME-Version: 1.0',
]);

// mail() может вернуть false — первичная запись уже сделана, обращение не теряется
@mail(MAIL_TO, $encodedSubject, $mailBody, $headers);

respond(true, 'Обращение принято. Ответ направим на указанный контакт.');
