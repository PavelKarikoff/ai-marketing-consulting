<?php
/**
 * Приёмник форм сайта marketing-ai-pk.ru на хостинге pavelkarikoff.ru (Timeweb, DF в РФ).
 *
 * Задачи (этап локализации по ФЗ-152, ст. 18):
 *  - принять обращение из формы, проверить honeypot/согласие/лимиты;
 *  - СДЕЛАТЬ ПЕРВИЧНУЮ ЗАПИСЬ данных в файловую систему хостинга в РФ (JSONL вне webroot);
 *  - отправить уведомление оператору на e-mail.
 *
 * Деплой: этот файл кладётся в public_html/api/leads-receiver.php домена pavelkarikoff.ru.
 * Локации: __DIR__ = .../public_html/api, поэтому каталог данных по умолчанию
 *          выбирается на 2 уровня выше — вне публичного корня.
 */

date_default_timezone_set('Europe/Moscow');
mb_internal_encoding('UTF-8');

const MAIL_TO      = 'pkarikov@yandex.ru';
const MAIL_FROM    = 'no-reply@pavelkarikoff.ru';
const MAIL_SUBJECT = 'Заявка с сайта marketing-ai-pk.ru';

// Разрешённые домены-источники форм (Origin проверяется)
const ALLOWED_ORIGINS = [
    'https://www.marketing-ai-pk.ru',
    'https://marketing-ai-pk.ru',
    'http://localhost:8090', // dev-сервер нового сайта
];

// Каталог первичного хранения: вне публичного корня (../.. от папки с этим файлом)
$LEADS_DIR = dirname(__DIR__, 2) . '/leads-data';
if (!is_dir($LEADS_DIR)) { @mkdir($LEADS_DIR, 0740, true); }
if (!is_dir($LEADS_DIR)) { $LEADS_DIR = __DIR__ . '/__leads-data'; @mkdir($LEADS_DIR, 0740, true); }

// ---------- Ответ клиенту ----------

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
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Метод не поддерживается']);
    exit;
}

function respond(bool $ok, string $message = ''): never {
    echo json_encode(['success' => $ok, 'message' => $message]);
    exit;
}

// ---------- Входные данные (multipart или JSON) ----------

$raw  = file_get_contents('php://input') ?: '';
$isJson = (($_SERVER['CONTENT_TYPE'] ?? '') && str_contains($_SERVER['CONTENT_TYPE'], 'application/json'));

if ($isJson) {
    $data = json_decode($raw, true) ?: [];
} else {
    $data = $_POST;
}

$clean = function (string $key, int $maxLen): string {
    $v = trim((string)($GLOBALS['data'][$key] ?? ''));
    $v = str_replace(["\0"], '', $v);
    return mb_substr(strip_tags($v), 0, $maxLen);
};

$name     = $clean('name', 100);
$contact  = $clean('contact', 160);
$company  = $clean('company', 200);
$task     = $clean('task', 2000);
$subject  = $clean('subject', 150) ?: 'Обращение с сайта marketing-ai-pk.ru';
// Защита от инъекции заголовков письма: Subject идёт в заголовок mail() — CR/LF там запрещены
$subject  = preg_replace('/[\r\n\x00]+/u', ' ', $subject);
$page     = $clean('page', 200);
$consent  = (bool)($data['consent'] ?? false);
$botcheck = trim((string)($data['botcheck'] ?? ''));

$ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '');
$ip = explode(',', $ip)[0];
$ip = trim(substr($ip, 0, 60));
$ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);

// ---------- Отсечение ботов ----------

// honeypot: человек поля не видит; бот может проставить — отвечаем «успешно» и молчим
if ($botcheck !== '') {
    respond(true, 'ok');
}

// ---------- Валидация ----------

if (!$consent) {
    respond(false, 'Отсутствует согласие на обработку персональных данных.');
}
if ($name === '' || $contact === '' || $task === '') {
    respond(false, 'Заполните обязательные поля.');
}

// Простой rate-limit: не более 10 обращений в минуту с одного IP
$rateFile = $LEADS_DIR . '/.rate.json';
$now = time();
$rate = is_file($rateFile) ? (json_decode((string)file_get_contents($rateFile), true) ?: []) : [];
$rate = array_filter($rate, fn(array $t) => ($t['t'] > $now - 60));
$sameIp = array_values(array_filter($rate, fn(array $t) => $t['ip'] === $ip));
if (count($sameIp) >= 10) {
    http_response_code(429);
    respond(false, 'Слишком много обращений с одного адреса. Попробуйте позже.');
}
$rate[] = ['t' => $now, 'ip' => $ip];
@file_put_contents($rateFile, json_encode($rate), LOCK_EX);

// ---------- Первичная запись: JSONL вне webroot (локализация по ст. 18 ФЗ-152) ----------

$leadFile = $LEADS_DIR . '/leads-' . date('Y-m') . '.jsonl';
$record = [
    'id'         => date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 8),
    'created_at' => date('c'),
    'subject'    => $subject,
    'page'       => $page,
    'name'       => $name,
    'contact'    => $contact,
    'company'    => $company,
    'task'       => $task,
    'ip'         => $ip,
    'ua'         => $ua,
];

$locked = @file_put_contents($leadFile, json_encode($record, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
if ($locked !== false) {
    // Каталог создаётся 0740; файл — без доступа на чтение посторонним
    @chmod($leadFile, 0640);
}
if ($locked === false) {
    error_log('leads-receiver: не удалось записать ' . $leadFile);
    respond(false, 'Не удалось принять обращение. Напишите напрямую на pkarikov@yandex.ru.');
}

// ---------- Уведомление оператору ----------

$mailBody = "Новое обращение с сайта marketing-ai-pk.ru\n\n"
    . "Форма: {$subject}\nСтраница: {$page}\n\n"
    . "Имя: {$name}\nКонтакт: {$contact}\n"
    . ($company !== '' ? "Компания: {$company}\n" : '')
    . "\nО задаче:\n{$task}\n\n"
    . "Время: " . date('d.m.Y H:i') . " (МСК)\n";

$encodedSubject = '=?UTF-8?B?' . base64_encode(MAIL_SUBJECT . ': ' . $subject) . '?=';
$headers = implode("\r\n", [
    'From: ' . MAIL_FROM,
    'Content-Type: text/plain; charset=UTF-8',
    'MIME-Version: 1.0',
]);

// mail() может вернуть false — первичная запись уже сделана, обращение не теряется
@mail(MAIL_TO, $encodedSubject, $mailBody, $headers);

respond(true, 'Обращение принято. Ответ направим на указанный контакт.');
