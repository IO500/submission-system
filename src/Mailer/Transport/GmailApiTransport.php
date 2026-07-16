<?php
declare(strict_types=1);

namespace App\Mailer\Transport;

use Cake\Http\Client;
use Cake\Mailer\AbstractTransport;
use Cake\Mailer\Message;
use Google\Auth\Credentials\ServiceAccountCredentials;

/**
 * Sends mail through the Gmail API using a Google service account with
 * domain-wide delegation (impersonating a Workspace user).
 *
 * Why: the Workspace org disables both app passwords and service-account keys'
 * password-based SMTP auth, and the server is on a shared IP (so IP-based relay
 * is unsafe). A service account with the gmail.send scope, delegated to send as
 * no-reply@io500.org, authenticates with a short-lived token — no shared secret
 * over SMTP, no IP allow-listing.
 *
 * Config (config/app_local.php EmailTransport.default):
 *   'className'   => \App\Mailer\Transport\GmailApiTransport::class,
 *   'keyFile'     => '/absolute/path/to/service-account.json',  // outside webroot, not in git
 *   'impersonate' => 'no-reply@io500.org',                      // the send-as Workspace user
 */
class GmailApiTransport extends AbstractTransport
{
    private const DEFAULT_SCOPE = 'https://www.googleapis.com/auth/gmail.send';
    private const SEND_ENDPOINT = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    /**
     * @param \Cake\Mailer\Message $message Email message.
     * @return array{headers: string, message: string}
     */
    public function send(Message $message): array
    {
        $keyFile = (string)$this->getConfig('keyFile');
        $impersonate = (string)$this->getConfig('impersonate');
        $scope = (string)($this->getConfig('scope') ?: self::DEFAULT_SCOPE);

        if ($keyFile === '' || !is_file($keyFile)) {
            throw new \RuntimeException("GmailApiTransport: service-account key file not found at '{$keyFile}'.");
        }
        if ($impersonate === '') {
            throw new \RuntimeException('GmailApiTransport: "impersonate" address is not configured.');
        }

        $key = json_decode((string)file_get_contents($keyFile), true);
        if (!is_array($key)) {
            throw new \RuntimeException('GmailApiTransport: service-account key file is not valid JSON.');
        }

        // Service account minting a token on behalf of the impersonated user
        // (requires domain-wide delegation for the gmail.send scope).
        $credentials = new ServiceAccountCredentials($scope, $key, $impersonate);
        $token = $credentials->fetchAuthToken();
        if (empty($token['access_token'])) {
            throw new \RuntimeException('GmailApiTransport: failed to obtain an access token.');
        }

        // Full RFC 822 message: header block (already includes MIME/Content-Type)
        // + blank line + multipart body.
        $headers = $message->getHeadersString([
            'from', 'sender', 'replyTo', 'readReceipt', 'returnPath', 'to', 'cc', 'bcc', 'subject',
        ]);
        $body = $message->getBodyString();
        $raw = $headers . "\r\n\r\n" . $body;
        $encoded = rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

        $response = (new Client())->post(
            self::SEND_ENDPOINT,
            json_encode(['raw' => $encoded]),
            ['headers' => [
                'Authorization' => 'Bearer ' . $token['access_token'],
                'Content-Type' => 'application/json',
            ]]
        );

        if (!$response->isOk()) {
            throw new \RuntimeException(
                'GmailApiTransport: send failed (HTTP ' . $response->getStatusCode() . '): ' . $response->getStringBody()
            );
        }

        return ['headers' => $headers, 'message' => $body];
    }
}
