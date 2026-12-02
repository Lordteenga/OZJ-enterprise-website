<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function send_json(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function clean_single_line($value): string
{
    if (!is_string($value)) {
        return '';
    }
    return trim((string) preg_replace('/[\r\n]+/', ' ', $value));
}

function clean_multi_line($value): string
{
    if (!is_string($value)) {
        return '';
    }
    return trim($value);
}

function escape_html(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/*
// --- Resend configuration (disabled for now; uncomment when ready to switch to Resend) ---
function load_config(): array
{
    $config = [
        'RESEND_API_KEY' => getenv('RESEND_API_KEY') ?: ($_SERVER['RESEND_API_KEY'] ?? ($_ENV['RESEND_API_KEY'] ?? '')),
        'RESEND_FROM_EMAIL' => getenv('RESEND_FROM_EMAIL') ?: ($_SERVER['RESEND_FROM_EMAIL'] ?? ($_ENV['RESEND_FROM_EMAIL'] ?? '')),
        'CONTACT_TO_EMAIL' => getenv('CONTACT_TO_EMAIL') ?: ($_SERVER['CONTACT_TO_EMAIL'] ?? ($_ENV['CONTACT_TO_EMAIL'] ?? '')),
    ];

    $candidates = [
        __DIR__ . '/config.php',
    ];

    if (!empty($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])) {
        $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
        $candidates[] = dirname($docRoot) . '/ozj-resend-config.php';
        $candidates[] = dirname($docRoot, 2) . '/ozj-resend-config.php';
    }

    foreach ($candidates as $file) {
        if (is_file($file) && is_readable($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                foreach (['RESEND_API_KEY', 'RESEND_FROM_EMAIL', 'CONTACT_TO_EMAIL'] as $key) {
                    if (empty($config[$key]) && !empty($loaded[$key]) && is_string($loaded[$key])) {
                        $config[$key] = trim($loaded[$key]);
                    }
                }
            }
        }
    }

    return $config;
}
*/

function build_email_html(array $data): string
{
    $rows = [
        ['Full Name', $data['fullName']],
        ['Company', $data['company']],
        ['Work Email', $data['email']],
        ['Phone', $data['phone'] !== '' ? $data['phone'] : '—'],
        ['Supply Requirement', $data['requirement']],
        ['Product', $data['product'] !== '' ? $data['product'] : '—'],
        ['Estimated Quantity', $data['quantity'] !== '' ? $data['quantity'] : '—'],
        ['Delivery Location', $data['location'] !== '' ? $data['location'] : '—'],
        ['Required Delivery Date', $data['date'] !== '' ? $data['date'] : '—'],
    ];

    $rowsHtml = '';
    foreach ($rows as [$label, $value]) {
        $rowsHtml .= '<tr>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;font-family:monospace;font-size:12px;text-transform:uppercase;letter-spacing:0.08em;color:#64748b;width:210px;vertical-align:top;">'
            . escape_html($label)
            . '</td>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;font-size:14px;color:#0f172a;vertical-align:top;">'
            . escape_html($value)
            . '</td>'
            . '</tr>';
    }

    $notesHtml = '';
    if ($data['notes'] !== '') {
        $notesHtml = '<div style="margin-top:20px;padding:16px;background:#f8fafc;border:1px solid #e5e7eb;">'
            . '<div style="font-family:monospace;font-size:11px;text-transform:uppercase;letter-spacing:0.08em;color:#64748b;margin-bottom:8px;">Additional Requirements</div>'
            . '<div style="font-size:14px;line-height:1.6;color:#0f172a;white-space:pre-wrap;">'
            . escape_html($data['notes'])
            . '</div></div>';
    }

    return '<div style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;">'
        . '<div style="background:#0b1f3a;padding:24px 28px;border-bottom:4px solid #f7941d;">'
        . '<div style="font-family:monospace;font-size:11px;letter-spacing:0.16em;text-transform:uppercase;color:#f7941d;">OZJ Oil &amp; Gas</div>'
        . '<h1 style="margin:8px 0 0;font-size:20px;line-height:1.3;color:#ffffff;">New Supply Enquiry</h1>'
        . '</div>'
        . '<div style="padding:24px 28px;">'
        . '<table style="width:100%;border-collapse:collapse;">' . $rowsHtml . '</table>'
        . $notesHtml
        . '</div></div>';
}

/*
// --- Resend API client (disabled for now; uncomment when ready to switch to Resend) ---
function build_email_text(array $data): string
{
    $lines = [
        'NEW SUPPLY ENQUIRY — OZJ OIL & GAS',
        '==================================',
        'Full Name: ' . $data['fullName'],
        'Company: ' . $data['company'],
        'Work Email: ' . $data['email'],
        'Phone: ' . ($data['phone'] !== '' ? $data['phone'] : '—'),
        'Supply Requirement: ' . $data['requirement'],
        'Product: ' . ($data['product'] !== '' ? $data['product'] : '—'),
        'Estimated Quantity: ' . ($data['quantity'] !== '' ? $data['quantity'] : '—'),
        'Delivery Location: ' . ($data['location'] !== '' ? $data['location'] : '—'),
        'Required Delivery Date: ' . ($data['date'] !== '' ? $data['date'] : '—'),
        '',
        'Additional Requirements:',
        $data['notes'] !== '' ? $data['notes'] : '—',
    ];

    return implode("\n", $lines);
}

function post_to_resend(string $apiKey, array $payload): array
{
    $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonBody === false) {
        return [500, ['message' => 'Failed to encode email payload.']];
    }

    if (function_exists('curl_init')) {
        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => $jsonBody,
        ]);

        $responseBody = curl_exec($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($responseBody === false) {
            error_log('Resend cURL error: ' . $curlError);
            return [502, ['message' => 'Failed to reach Resend API.']];
        }

        $decoded = json_decode($responseBody, true);
        return [$statusCode, is_array($decoded) ? $decoded : []];
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Authorization: Bearer {$apiKey}\r\nContent-Type: application/json\r\n",
            'content' => $jsonBody,
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ]);

    $responseBody = @file_get_contents('https://api.resend.com/emails', false, $context);
    $statusCode = 502;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $matches)) {
        $statusCode = (int) $matches[1];
    }

    if ($responseBody === false) {
        return [502, ['message' => 'Failed to reach Resend API.']];
    }

    $decoded = json_decode($responseBody, true);
    return [$statusCode, is_array($decoded) ? $decoded : []];
}
*/

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    send_json(405, ['error' => 'Method not allowed']);
}

$rawInput = file_get_contents('php://input');
if ($rawInput === false || strlen($rawInput) > 65536) {
    send_json(400, ['error' => 'Invalid or oversized request body.']);
}

$raw = $rawInput !== '' ? json_decode($rawInput, true) : [];
if (!is_array($raw)) {
    send_json(400, ['error' => 'Invalid JSON request body.']);
}

$data = [
    'fullName' => clean_single_line($raw['fullName'] ?? ''),
    'company' => clean_single_line($raw['company'] ?? ''),
    'email' => clean_single_line($raw['email'] ?? ''),
    'phone' => clean_single_line($raw['phone'] ?? ''),
    'requirement' => clean_single_line($raw['requirement'] ?? ''),
    'product' => clean_single_line($raw['product'] ?? ''),
    'quantity' => clean_single_line($raw['quantity'] ?? ''),
    'location' => clean_single_line($raw['location'] ?? ''),
    'date' => clean_single_line($raw['date'] ?? ''),
    'notes' => clean_multi_line($raw['notes'] ?? ''),
];

$errors = [];
if ($data['fullName'] === '') {
    $errors['fullName'] = 'Please enter your full name';
}
if ($data['company'] === '') {
    $errors['company'] = 'Please enter your company';
}
if ($data['email'] === '') {
    $errors['email'] = 'Please enter your work email';
} elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Enter a valid email address';
}
if ($data['requirement'] === '') {
    $errors['requirement'] = 'Select a supply requirement';
}

if (!empty($errors)) {
    send_json(400, [
        'error' => 'Please check the required fields and try again.',
        'errors' => $errors,
    ]);
}

$toEmail = 'operations@ozjenterprise.com';
$subject = 'Supply Enquiry: ' . $data['requirement'] . ' — ' . $data['company'];
$encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
$htmlBody = build_email_html($data);

$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/html; charset=UTF-8',
    'From: OZJ Supply Enquiry <noreply@ozjenterprise.com>',
    'Reply-To: ' . $data['email'],
];

$sent = @mail($toEmail, $encodedSubject, $htmlBody, implode("\r\n", $headers));

if (!$sent) {
    error_log('PHP mail() failed when sending supply enquiry to ' . $toEmail);
    send_json(502, [
        'error' => 'Unable to send your request right now. Please email operations@ozjenterprise.com directly.',
    ]);
}

send_json(200, ['ok' => true]);

/*
// --- Resend delivery block (disabled for now; replace the mail() block above with this later) ---
$config = load_config();
$apiKey = $config['RESEND_API_KEY'];
if ($apiKey === '') {
    send_json(500, [
        'error' => 'Email service is not configured. Missing RESEND_API_KEY on server.',
    ]);
}

$toEmail = $config['CONTACT_TO_EMAIL'] !== '' ? $config['CONTACT_TO_EMAIL'] : 'operations@ozjenterprise.com';
$fromEmail = $config['RESEND_FROM_EMAIL'] !== '' ? $config['RESEND_FROM_EMAIL'] : 'OZJ Supply Enquiry <onboarding@resend.dev>';

[$statusCode, $result] = post_to_resend($apiKey, [
    'from' => $fromEmail,
    'to' => [$toEmail],
    'reply_to' => $data['email'],
    'subject' => 'Supply Enquiry: ' . $data['requirement'] . ' — ' . $data['company'],
    'html' => build_email_html($data),
    'text' => build_email_text($data),
]);

if ($statusCode < 200 || $statusCode >= 300) {
    $detail = $result['message'] ?? ($result['error']['message'] ?? 'Failed to send email via Resend');
    error_log('Resend API error (' . $statusCode . '): ' . $detail);
    send_json(502, [
        'error' => 'Unable to send your request right now. Please try again or email us directly.',
    ]);
}

send_json(200, [
    'ok' => true,
    'id' => $result['id'] ?? null,
]);
*/
