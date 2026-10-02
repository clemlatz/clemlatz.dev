<?php

declare(strict_types=1);

const RECIPIENT = 'hello@clemlatz.dev';
const REDIRECT_URL = '/merci.html';
const MIN_FILL_SECONDS = 3;
const MAX_TOKEN_AGE_SECONDS = 86400;
const RATE_LIMIT_SECONDS = 60;
const MAX_MESSAGE_LENGTH = 5000;
const MAX_FIELD_LENGTH = 200;
const MAX_LINKS = 2;

function secret(): string
{
    $secret = getenv('CONTACT_SECRET');
    if ($secret === false || $secret === '') {
        http_response_code(500);
        exit('Server misconfigured');
    }
    return $secret;
}

function sign(string $timestamp): string
{
    return hash_hmac('sha256', $timestamp, secret());
}

function isTokenValid(string $token): bool
{
    $parts = explode('.', $token);
    if (count($parts) !== 2 || !ctype_digit($parts[0])) {
        return false;
    }
    [$timestamp, $signature] = $parts;
    if (!hash_equals(sign($timestamp), $signature)) {
        return false;
    }
    $age = time() - (int) $timestamp;
    return $age >= MIN_FILL_SECONDS && $age <= MAX_TOKEN_AGE_SECONDS;
}

function isRateLimited(): bool
{
    $file = sys_get_temp_dir() . '/contact_' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    $last = is_file($file) ? (int) file_get_contents($file) : 0;
    if (time() - $last < RATE_LIMIT_SECONDS) {
        return true;
    }
    file_put_contents($file, (string) time());
    return false;
}

function singleLine(string $value): string
{
    return trim(preg_replace('/\s+/', ' ', $value) ?? '');
}

function pretendSuccess(): never
{
    header('Location: ' . REDIRECT_URL, true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $timestamp = (string) time();
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    exit($timestamp . '.' . sign($timestamp));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$name = singleLine((string) ($_POST['name'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$subject = singleLine((string) ($_POST['subject'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));

if ($name === '' || $email === '' || $subject === '' || $message === '') {
    http_response_code(400);
    exit('Missing required fields');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    exit('Invalid email address');
}

if (
    mb_strlen($name) > MAX_FIELD_LENGTH
    || mb_strlen($subject) > MAX_FIELD_LENGTH
    || mb_strlen($message) > MAX_MESSAGE_LENGTH
) {
    http_response_code(400);
    exit('Field too long');
}

// Spam detected: answer as if it succeeded so bots do not adapt.
if (trim((string) ($_POST['website'] ?? '')) !== '') {
    pretendSuccess();
}

if (!isTokenValid((string) ($_POST['token'] ?? ''))) {
    pretendSuccess();
}

if (preg_match_all('#https?://#i', $message) > MAX_LINKS) {
    pretendSuccess();
}

if (isRateLimited()) {
    http_response_code(429);
    exit('Too many requests');
}

$mailSubject = '[Formulaire de contact] ' . $subject;
$mailBody = "Nom : $name\nE-mail : $email\n\n$message";
$headers = [
    'From: ' . RECIPIENT,
    'Reply-To: ' . $email,
    'Content-Type: text/plain; charset=UTF-8',
];

mail(RECIPIENT, $mailSubject, $mailBody, implode("\r\n", $headers));

pretendSuccess();
