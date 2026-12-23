<?php
declare(strict_types=1);

const FORMSPREE_ENDPOINT = 'https://formspree.io/f/xnpnpvzy';

function render_response(string $title, string $message, int $status = 200): void
{
    http_response_code($status);
    ?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?> | SPR</title>
<style>body{margin:0;font-family:Arial,Helvetica,sans-serif;color:#151515;background:#f5f5f6}main{width:min(720px,calc(100vw - 40px));margin:12vh auto;padding:42px;box-sizing:border-box;background:#fff;border:1px solid #e6e6e8}h1{margin:0 0 14px;font-family:Georgia,serif;font-size:42px;line-height:1.15}p{margin:0 0 24px;color:#666a72;line-height:1.7}a{display:inline-flex;min-height:44px;align-items:center;padding:0 20px;color:#fff;background:#ca3828;text-decoration:none;font-weight:700}</style></head>
<body><main><h1><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h1><p><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p><a href="/contact/">Back to Contact</a></main></body>
</html>
    <?php
    exit;
}

function clean_line($value): string
{
    $value = is_string($value) ? trim($value) : '';
    return str_replace(array("\r", "\n", "\0"), ' ', $value);
}

function client_ip(): string
{
    $ip = clean_line($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'Unavailable';
}

function forward_to_formspree(array $payload): bool
{
    $body = http_build_query($payload, '', '&', PHP_QUERY_RFC3986);
    if (function_exists('curl_init')) {
        $curl = curl_init(FORMSPREE_ENDPOINT);
        curl_setopt_array($curl, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => array('Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ));
        curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $success = curl_errno($curl) === 0 && $status >= 200 && $status < 300;
        curl_close($curl);
        return $success;
    }

    $context = stream_context_create(array('http' => array(
        'method' => 'POST',
        'header' => "Accept: application/json\r\nContent-Type: application/x-www-form-urlencoded\r\n",
        'content' => $body,
        'timeout' => 20,
        'ignore_errors' => true,
    )));
    $result = @file_get_contents(FORMSPREE_ENDPOINT, false, $context);
    $statusLine = $http_response_header[0] ?? '';
    return $result !== false && preg_match('/\s2\d\d\s/', $statusLine) === 1;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    render_response('Method Not Allowed', 'Please submit your inquiry from the website contact form.', 405);
}
if (!empty($_POST['_gotcha'])) {
    render_response('Inquiry Sent', 'Thank you. Your message has been received.');
}

$required = array('name', 'email', 'phone', 'company', 'product', 'message');
$payload = array();
foreach ($required as $field) {
    $payload[$field] = clean_line($_POST[$field] ?? '');
    if ($payload[$field] === '') {
        render_response('Missing Required Fields', 'Please complete all required fields.', 400);
    }
}
if (!filter_var($payload['email'], FILTER_VALIDATE_EMAIL)) {
    render_response('Invalid Email Address', 'Please enter a valid email address.', 400);
}

$optionalFields = array('source_page', 'page_url', 'referrer', 'user_agent', 'device_platform', 'browser_language', 'timezone', 'screen_size');
foreach ($optionalFields as $field) {
    $payload[$field] = clean_line($_POST[$field] ?? '');
}

$payload['submitted_at'] = gmdate('Y-m-d H:i:s') . ' UTC';
$payload['remote_ip'] = client_ip();
$payload['server_referer'] = clean_line($_SERVER['HTTP_REFERER'] ?? 'Unavailable');
$payload['server_user_agent'] = clean_line($_SERVER['HTTP_USER_AGENT'] ?? 'Unavailable');
$payload['_subject'] = 'New website inquiry from ' . $payload['name'];

if (!forward_to_formspree($payload)) {
    error_log('[SPR inquiry] Formspree forwarding failed.');
    render_response('Inquiry Not Sent', 'Sorry, the inquiry could not be sent. Please email mannie@sprpowersupply.com directly.', 502);
}

render_response('Inquiry Sent', 'Thank you. Your message has been sent to SPR. We will reply as soon as possible.');
