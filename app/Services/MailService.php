<?php
namespace App\Services;

use Throwable;

/**
 * MYSLIP.IN — Robust SMTP Mail Service
 * 
 * Provides automated transactional emails including welcome emails,
 * password reset notifications, and security alerts via secure SMTP.
 */
class MailService
{
    private array $config;

    public function __construct(?array $config = null)
    {
        if ($config !== null) {
            $this->config = $config;
        } else {
            $configFile = __DIR__ . '/../Config/mail.php';
            if (file_exists($configFile)) {
                $this->config = require $configFile;
            } else {
                $this->config = [
                    'driver' => 'smtp',
                    'host' => 'smtp.stackmail.com',
                    'port' => 465,
                    'encryption' => 'ssl',
                    'username' => 'support@myslip.in',
                    'password' => 'Myslip@321',
                    'from' => [
                        'address' => 'support@myslip.in',
                        'name' => 'MYSLIP'
                    ],
                    'timeout' => 15
                ];
            }
        }
    }

    /**
     * Send an email via SMTP
     * 
     * @param string $to Recipient email address
     * @param string $toName Recipient display name
     * @param string $subject Email subject
     * @param string $htmlBody HTML content
     * @param string|null $altBody Plain-text fallback
     * @return bool True if accepted by SMTP server, false otherwise
     */
    public function send(string $to, string $toName, string $subject, string $htmlBody, ?string $altBody = null): bool
    {
        $to = trim($to);
        if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log("MailService: Invalid recipient email address [{$to}]");
            return false;
        }

        $host = $this->config['host'] ?? 'smtp.stackmail.com';
        $port = (int)($this->config['port'] ?? 465);
        $encryption = strtolower($this->config['encryption'] ?? 'ssl');
        $username = $this->config['username'] ?? 'support@myslip.in';
        $password = $this->config['password'] ?? '';
        $fromEmail = $this->config['from']['address'] ?? 'support@myslip.in';
        $fromName = $this->config['from']['name'] ?? 'MYSLIP';
        $timeout = (int)($this->config['timeout'] ?? 15);

        $socket = null;
        try {
            $socketAddress = ($encryption === 'ssl') ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
            $errno = 0;
            $errstr = '';

            $context = stream_context_create([
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ]);

            $socket = @stream_socket_client($socketAddress, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
            if (!$socket) {
                error_log("MailService: Socket connection failed to {$socketAddress}: {$errstr} ({$errno})");
                return false;
            }

            stream_set_timeout($socket, $timeout);

            // Read initial greeting
            $res = $this->readResponse($socket);
            if (substr($res, 0, 3) !== '220') {
                error_log("MailService: Invalid greeting from SMTP: {$res}");
                $this->closeSocket($socket);
                return false;
            }

            // Send EHLO
            $clientDomain = 'myslip.in';
            $ehloRes = $this->sendCommand($socket, "EHLO {$clientDomain}");
            if (substr($ehloRes, 0, 3) !== '250') {
                $ehloRes = $this->sendCommand($socket, "HELO {$clientDomain}");
                if (substr($ehloRes, 0, 3) !== '250') {
                    error_log("MailService: HELO/EHLO failed: {$ehloRes}");
                    $this->closeSocket($socket);
                    return false;
                }
            }

            // Handle STARTTLS if non-SSL port
            if ($encryption === 'tls' && $port !== 465) {
                $startTlsRes = $this->sendCommand($socket, "STARTTLS");
                if (substr($startTlsRes, 0, 3) === '220') {
                    if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                        error_log("MailService: Failed to establish STARTTLS encryption");
                        $this->closeSocket($socket);
                        return false;
                    }
                    $this->sendCommand($socket, "EHLO {$clientDomain}");
                }
            }

            // Authenticate if credentials provided
            if (!empty($username) && !empty($password)) {
                $authRes = $this->sendCommand($socket, "AUTH LOGIN");
                if (substr($authRes, 0, 3) !== '334') {
                    error_log("MailService: AUTH LOGIN not supported or rejected: {$authRes}");
                    $this->closeSocket($socket);
                    return false;
                }

                $userRes = $this->sendCommand($socket, base64_encode($username));
                if (substr($userRes, 0, 3) !== '334') {
                    error_log("MailService: SMTP Username rejected: {$userRes}");
                    $this->closeSocket($socket);
                    return false;
                }

                $passRes = $this->sendCommand($socket, base64_encode($password));
                if (substr($passRes, 0, 3) !== '235') {
                    error_log("MailService: SMTP Password authentication failed: {$passRes}");
                    $this->closeSocket($socket);
                    return false;
                }
            }

            // MAIL FROM
            $mailFromRes = $this->sendCommand($socket, "MAIL FROM:<{$fromEmail}>");
            if (substr($mailFromRes, 0, 3) !== '250') {
                error_log("MailService: MAIL FROM failed: {$mailFromRes}");
                $this->closeSocket($socket);
                return false;
            }

            // RCPT TO
            $rcptToRes = $this->sendCommand($socket, "RCPT TO:<{$to}>");
            if (substr($rcptToRes, 0, 3) !== '250' && substr($rcptToRes, 0, 3) !== '251') {
                error_log("MailService: RCPT TO failed for {$to}: {$rcptToRes}");
                $this->closeSocket($socket);
                return false;
            }

            // DATA
            $dataRes = $this->sendCommand($socket, "DATA");
            if (substr($dataRes, 0, 3) !== '354') {
                error_log("MailService: DATA command rejected: {$dataRes}");
                $this->closeSocket($socket);
                return false;
            }

            // Headers & Body
            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
            $encodedToName = !empty($toName) ? '=?UTF-8?B?' . base64_encode($toName) . '?=' : '';
            $toHeader = $encodedToName !== '' ? "{$encodedToName} <{$to}>" : "<{$to}>";
            $messageId = '<' . md5(uniqid(microtime(), true)) . '@myslip.in>';

            $headers = [
                "Date: " . date('r'),
                "From: {$encodedFromName} <{$fromEmail}>",
                "Reply-To: {$encodedFromName} <{$fromEmail}>",
                "To: {$toHeader}",
                "Subject: {$encodedSubject}",
                "Message-ID: {$messageId}",
                "MIME-Version: 1.0",
                "X-Mailer: MYSLIP-MailEngine/1.0",
                "Content-Type: text/html; charset=UTF-8",
                "Content-Transfer-Encoding: base64"
            ];

            // Build payload
            $headerStr = implode("\r\n", $headers);
            $bodyPayload = chunk_split(base64_encode($htmlBody));
            $fullMessage = $headerStr . "\r\n\r\n" . $bodyPayload . "\r\n.\r\n";

            fputs($socket, $fullMessage);
            $finalRes = $this->readResponse($socket);

            if (substr($finalRes, 0, 3) !== '250') {
                error_log("MailService: Message delivery rejected: {$finalRes}");
                $this->closeSocket($socket);
                return false;
            }

            // QUIT
            $this->sendCommand($socket, "QUIT");
            $this->closeSocket($socket);
            return true;

        } catch (Throwable $e) {
            error_log("MailService Exception: " . $e->getMessage());
            if ($socket) {
                $this->closeSocket($socket);
            }
            return false;
        }
    }

    /**
     * Ensure a URL is fully qualified with scheme and domain (e.g. https://myslip.in/...)
     */
    public static function absoluteUrl(string $path = ''): string
    {
        $trimmed = trim($path);
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        $domain = '';
        if (!empty($_SERVER['HTTP_HOST'])) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ($_SERVER['SERVER_PORT'] ?? 80) == 443
                || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
                || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on');

            if (str_contains($_SERVER['HTTP_HOST'], 'myslip.in')) {
                $isHttps = true;
            }

            $scheme = $isHttps ? 'https://' : 'http://';
            $domain = $scheme . $_SERVER['HTTP_HOST'];
        }

        if (empty($domain)) {
            $appUrl = function_exists('env') ? env('APP_URL', '') : '';
            if (!empty($appUrl) && (str_starts_with($appUrl, 'http://') || str_starts_with($appUrl, 'https://'))) {
                $domain = rtrim($appUrl, '/');
            }
        }

        if (empty($domain) || str_contains($domain, 'localhost') || str_contains($domain, '127.0.0.1')) {
            $domain = 'https://myslip.in';
        }

        $cleanPath = '/' . ltrim($trimmed, '/');
        return rtrim($domain, '/') . $cleanPath;
    }

    /**
     * Send Welcome Email to newly registered tenant
     */
    public static function sendWelcomeEmail(array $user, ?array $company = null): bool
    {
        $email = $user['email'] ?? '';
        $name = $user['full_name'] ?? 'Valued Customer';
        $mobile = $user['mobile'] ?? '';
        $companyName = $company['company_name'] ?? '';

        if (empty($email)) {
            return false;
        }

        $appUrl = self::absoluteUrl('/');
        $loginUrl = self::absoluteUrl('/login');
        $dashboardUrl = self::absoluteUrl('/dashboard');
        $subject = 'Welcome to MYSLIP — Your Billing & Accounting Platform!';

        $companySection = '';
        if (!empty($companyName)) {
            $companySection = '
            <tr>
                <td style="padding: 8px 12px; color: #64748b; font-size: 14px; font-weight: 500;">Company / Firm:</td>
                <td style="padding: 8px 12px; color: #0f172a; font-size: 14px; font-weight: 600;">' . htmlspecialchars($companyName) . '</td>
            </tr>';
        }

        $htmlBody = self::renderTemplate([
            'preheader' => 'Welcome to MYSLIP! Start generating GST/Non-GST invoices and manage your accounts with ease.',
            'title' => 'Welcome to MYSLIP!',
            'subtitle' => 'Smart, Simple Billing & Accounting for Modern Businesses',
            'content' => '
                <p style="margin: 0 0 16px 0; font-size: 16px; line-height: 1.6; color: #1e293b;">
                    Hello <strong>' . htmlspecialchars($name) . '</strong>,
                </p>
                <p style="margin: 0 0 20px 0; font-size: 15px; line-height: 1.6; color: #475569;">
                    Thank you for choosing <strong>MYSLIP</strong>. We are thrilled to welcome you! Your account has been successfully created, and your <strong>30-Day Free Trial</strong> with unlimited full features is now active.
                </p>

                <!-- Account Summary Box -->
                <div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px; margin-bottom: 24px;">
                    <h3 style="margin: 0 0 12px 0; font-size: 15px; font-weight: 700; color: #0f172a; text-transform: uppercase; letter-spacing: 0.5px;">
                        📌 Account Details
                    </h3>
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr>
                            <td style="padding: 6px 12px; color: #64748b; font-size: 14px; font-weight: 500; width: 38%;">Full Name:</td>
                            <td style="padding: 6px 12px; color: #0f172a; font-size: 14px; font-weight: 600;">' . htmlspecialchars($name) . '</td>
                        </tr>
                        <tr>
                            <td style="padding: 6px 12px; color: #64748b; font-size: 14px; font-weight: 500;">Login Email:</td>
                            <td style="padding: 6px 12px; color: #0284c7; font-size: 14px; font-weight: 600;">' . htmlspecialchars($email) . '</td>
                        </tr>
                        ' . (!empty($mobile) ? '
                        <tr>
                            <td style="padding: 6px 12px; color: #64748b; font-size: 14px; font-weight: 500;">Registered Mobile:</td>
                            <td style="padding: 6px 12px; color: #0f172a; font-size: 14px; font-weight: 600;">' . htmlspecialchars($mobile) . '</td>
                        </tr>' : '') . '
                        ' . $companySection . '
                        <tr>
                            <td style="padding: 6px 12px; color: #64748b; font-size: 14px; font-weight: 500;">Plan / License:</td>
                            <td style="padding: 6px 12px; color: #16a34a; font-size: 14px; font-weight: 700;">30-Day Free Trial (All Features Included)</td>
                        </tr>
                    </table>
                </div>

                <!-- Feature Highlights -->
                <h3 style="margin: 0 0 12px 0; font-size: 15px; font-weight: 700; color: #0f172a;">
                    🚀 What You Can Do with MYSLIP:
                </h3>
                <ul style="margin: 0 0 24px 0; padding-left: 20px; color: #475569; font-size: 14px; line-height: 1.8;">
                    <li><strong>Quick Invoicing:</strong> Generate professional GST & Non-GST sales invoices in A4, A5, and 3-inch thermal slip formats.</li>
                    <li><strong>Customer & Vendor Ledgers:</strong> Record receipts, payments, and view real-time outstanding balances.</li>
                    <li><strong>Stock & Inventory:</strong> Manage products, categories, barcode lookups, and track low stock alerts.</li>
                    <li><strong>Tax Reports:</strong> Real-time GSTR-1, GSTR-3B summaries, and financial balance sheets.</li>
                    <li><strong>Cross-Platform Access:</strong> Use securely from any web browser or download the dedicated Windows Desktop App.</li>
                </ul>

                <!-- CTA Button -->
                <div style="text-align: center; margin: 30px 0 24px 0;">
                    <a href="' . htmlspecialchars($loginUrl) . '" 
                       style="background: linear-gradient(135deg, #0284c7, #0369a1); color: #ffffff; text-decoration: none; padding: 14px 34px; border-radius: 6px; font-weight: 700; font-size: 16px; display: inline-block; box-shadow: 0 4px 12px rgba(2, 132, 199, 0.35);">
                        Log In to Your Dashboard →
                    </a>
                </div>

                <p style="margin: 0 0 10px 0; font-size: 14px; color: #64748b; text-align: center;">
                    Or visit directly: <a href="' . htmlspecialchars($loginUrl) . '" style="color: #0284c7; text-decoration: underline;">' . htmlspecialchars($loginUrl) . '</a>
                </p>
            '
        ]);

        $instance = new self();
        return $instance->send($email, $name, $subject, $htmlBody);
    }

    /**
     * Send Password Reset Link Email
     */
    public static function sendPasswordResetEmail(string $email, string $name, string $resetUrl, int $expiresMinutes = 60): bool
    {
        $email = trim($email);
        $name = trim($name) ?: 'Valued User';

        if (empty($email)) {
            return false;
        }

        // Guarantee fully qualified absolute destination URL
        $resetUrl = self::absoluteUrl($resetUrl);

        $subject = 'Reset Your MYSLIP Password';

        $htmlBody = self::renderTemplate([
            'preheader' => 'Instructions to reset your MYSLIP password.',
            'title' => 'Password Reset Request',
            'subtitle' => 'Follow the instructions below to reset your password',
            'content' => '
                <p style="margin: 0 0 16px 0; font-size: 16px; line-height: 1.6; color: #1e293b;">
                    Hello <strong>' . htmlspecialchars($name) . '</strong>,
                </p>
                <p style="margin: 0 0 20px 0; font-size: 15px; line-height: 1.6; color: #475569;">
                    We received a request to reset the password for your MYSLIP account associated with <strong style="color: #0284c7;">' . htmlspecialchars($email) . '</strong>.
                </p>

                <!-- CTA Button -->
                <div style="text-align: center; margin: 28px 0;">
                    <a href="' . htmlspecialchars($resetUrl) . '" 
                       style="background: linear-gradient(135deg, #0284c7, #0369a1); color: #ffffff; text-decoration: none; padding: 14px 34px; border-radius: 6px; font-weight: 700; font-size: 16px; display: inline-block; box-shadow: 0 4px 12px rgba(2, 132, 199, 0.35);">
                        Reset My Password →
                    </a>
                </div>

                <!-- Security Box -->
                <div style="background-color: #fffbeb; border: 1px solid #fef3c7; border-left: 4px solid #f59e0b; border-radius: 6px; padding: 14px 18px; margin-bottom: 24px;">
                    <p style="margin: 0; font-size: 13.5px; line-height: 1.5; color: #92400e;">
                        ⏳ <strong>Time Limit:</strong> This reset link is valid for <strong>' . $expiresMinutes . ' minutes</strong>. Once expired, you will need to request a new link.
                    </p>
                </div>

                <p style="margin: 0 0 12px 0; font-size: 14px; line-height: 1.6; color: #64748b;">
                    If the button above does not work, copy and paste the following URL into your browser address bar:
                </p>
                <div style="background: #f1f5f9; padding: 10px 14px; border-radius: 6px; word-break: break-all; font-family: monospace; font-size: 13px; color: #0284c7; margin-bottom: 24px;">
                    <a href="' . htmlspecialchars($resetUrl) . '" style="color: #0284c7; text-decoration: none;">' . htmlspecialchars($resetUrl) . '</a>
                </div>

                <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 24px 0;">

                <p style="margin: 0; font-size: 13px; line-height: 1.5; color: #94a3b8;">
                    🔒 <strong>Did not request this?</strong> If you did not make this request, you can safely ignore this email. Your password will remain unchanged and your account remains secure.
                </p>
            '
        ]);

        $instance = new self();
        return $instance->send($email, $name, $subject, $htmlBody);
    }

    /**
     * Send Password Changed Security Notification
     */
    public static function sendPasswordChangedNotification(string $email, string $name): bool
    {
        $email = trim($email);
        $name = trim($name) ?: 'Valued User';

        if (empty($email)) {
            return false;
        }

        $subject = 'Security Alert: Your MYSLIP Password Was Changed';
        $loginUrl = self::absoluteUrl('/login');

        $htmlBody = self::renderTemplate([
            'preheader' => 'Security Alert: Your MYSLIP password was recently updated.',
            'title' => 'Password Changed Successfully',
            'subtitle' => 'Security notification for your MYSLIP account',
            'content' => '
                <p style="margin: 0 0 16px 0; font-size: 16px; line-height: 1.6; color: #1e293b;">
                    Hello <strong>' . htmlspecialchars($name) . '</strong>,
                </p>
                <p style="margin: 0 0 20px 0; font-size: 15px; line-height: 1.6; color: #475569;">
                    The password for your MYSLIP account (<strong style="color: #0284c7;">' . htmlspecialchars($email) . '</strong>) was recently changed on <strong>' . date('d M Y, h:i A') . ' IST</strong>.
                </p>

                <div style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-left: 4px solid #16a34a; border-radius: 6px; padding: 14px 18px; margin-bottom: 24px;">
                    <p style="margin: 0; font-size: 14px; line-height: 1.5; color: #166534;">
                        ✅ If you made this change yourself, no further action is required. You can log in using your new password.
                    </p>
                </div>

                <div style="text-align: center; margin: 24px 0;">
                    <a href="' . htmlspecialchars($loginUrl) . '" 
                       style="background: #0284c7; color: #ffffff; text-decoration: none; padding: 12px 30px; border-radius: 6px; font-weight: 700; font-size: 15px; display: inline-block;">
                        Log In to MYSLIP
                    </a>
                </div>

                <p style="margin: 0; font-size: 13.5px; line-height: 1.6; color: #dc2626;">
                    ⚠️ <strong>Did not make this change?</strong> Please contact our support team immediately at <a href="mailto:support@myslip.in" style="color: #dc2626; font-weight: bold;">support@myslip.in</a> to secure your account.
                </p>
            '
        ]);

        $instance = new self();
        return $instance->send($email, $name, $subject, $htmlBody);
    }

    /**
     * Common responsive email template shell
     */
    private static function renderTemplate(array $params): string
    {
        $preheader = $params['preheader'] ?? '';
        $title = $params['title'] ?? 'MYSLIP';
        $subtitle = $params['subtitle'] ?? '';
        $content = $params['content'] ?? '';
        $year = date('Y');

        return '
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . htmlspecialchars($title) . '</title>
    <!--[if mso]>
    <style type="text/css">
        body, table, td { font-family: Arial, Helvetica, sans-serif !important; }
    </style>
    <![endif]-->
</head>
<body style="margin: 0; padding: 0; background-color: #f1f5f9; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased; color: #334155;">

    <!-- Preheader Hidden Text -->
    <div style="display: none; font-size: 1px; color: #f1f5f9; line-height: 1px; max-height: 0px; max-width: 0px; opacity: 0; overflow: hidden;">
        ' . htmlspecialchars($preheader) . '
    </div>

    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f1f5f9; padding: 30px 15px;">
        <tr>
            <td align="center">
                
                <!-- Main Container -->
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border-radius: 10px; overflow: hidden; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05); border: 1px solid #e2e8f0;">
                    
                    <!-- Header -->
                    <tr>
                        <td style="background-color: #0f172a; padding: 30px 35px; text-align: center;">
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                                <tr>
                                    <td align="center">
                                        <div style="display: inline-block; vertical-align: middle;">
                                            <span style="font-size: 26px; font-weight: 800; color: #ffffff; letter-spacing: 0.5px;">
                                                MY<span style="color: #38bdf8;">SLIP</span>
                                            </span>
                                            <div style="font-size: 12px; color: #94a3b8; margin-top: 4px; font-weight: 500; letter-spacing: 0.5px;">
                                                BILLING & ACCOUNTING MADE SIMPLE
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Title Banner -->
                    <tr>
                        <td style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); padding: 18px 35px; text-align: center; color: #ffffff;">
                            <h1 style="margin: 0; font-size: 20px; font-weight: 700; letter-spacing: 0.3px;">
                                ' . htmlspecialchars($title) . '
                            </h1>
                            ' . (!empty($subtitle) ? '
                            <p style="margin: 5px 0 0 0; font-size: 13.5px; opacity: 0.9; font-weight: 400;">
                                ' . htmlspecialchars($subtitle) . '
                            </p>' : '') . '
                        </td>
                    </tr>

                    <!-- Content Body -->
                    <tr>
                        <td style="padding: 35px 35px 25px 35px; background-color: #ffffff;">
                            ' . $content . '
                        </td>
                    </tr>

                    <!-- Need Help & Support Section -->
                    <tr>
                        <td style="padding: 20px 35px; background-color: #f8fafc; border-top: 1px solid #e2e8f0; text-align: center;">
                            <p style="margin: 0 0 6px 0; font-size: 13.5px; font-weight: 600; color: #334155;">
                                Need Help or Have Questions?
                            </p>
                            <p style="margin: 0; font-size: 13px; color: #64748b;">
                                Our support team is here for you. Email us at 
                                <a href="mailto:support@myslip.in" style="color: #0284c7; text-decoration: none; font-weight: 600;">support@myslip.in</a>
                                or visit <a href="https://myslip.in" style="color: #0284c7; text-decoration: none; font-weight: 600;">myslip.in</a>
                            </p>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #0f172a; padding: 22px 35px; text-align: center; color: #94a3b8; font-size: 12px; line-height: 1.5;">
                            <p style="margin: 0 0 6px 0;">
                                &copy; ' . $year . ' <strong>MYSLIP.IN</strong>. All rights reserved.
                            </p>
                            <p style="margin: 0; font-size: 11px; color: #64748b;">
                                This is an automated transactional message regarding your MYSLIP account activity.
                            </p>
                        </td>
                    </tr>

                </table>
                <!-- /Main Container -->

            </td>
        </tr>
    </table>

</body>
</html>';
    }

    /**
     * Send command to SMTP stream and get response
     */
    private function sendCommand($socket, string $command): string
    {
        fputs($socket, $command . "\r\n");
        return $this->readResponse($socket);
    }

    /**
     * Read multi-line response from SMTP stream
     */
    private function readResponse($socket): string
    {
        $response = '';
        while (!feof($socket)) {
            $line = fgets($socket, 512);
            if ($line === false) {
                break;
            }
            $response .= $line;
            // In RFC 821/2821/5321, multi-line reply has hyphen at position 4, e.g. "250-..."
            // Last line has space, e.g. "250 ..."
            if (strlen($line) >= 4 && substr($line, 3, 1) === ' ') {
                break;
            }
        }
        return trim($response);
    }

    /**
     * Safely close socket
     */
    private function closeSocket($socket): void
    {
        if (is_resource($socket)) {
            @fclose($socket);
        }
    }
}
