<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * WaWaBot — WhatsApp API client for CodeIgniter 3
 *
 * @example
 * $this->load->library('WaWaBot', array(
 *     'api_key'    => 'your-api-key',
 *     'account_id' => 'user-1',
 * ));
 * $this->wawabot->sendText('6281234567890', 'Halo!');
 */
class WaWaBot
{
    /** @var string */
    protected $baseUrl = 'https://wa-api.wawabot.id/';

    /** @var string */
    protected $apiKey = '';

    /** @var string */
    protected $accountId = '';

    /** @var int */
    protected $timeout = 30;

    public function __construct(array $config = array())
    {
        $ci =& get_instance();
        $ci->config->load('wawabot', TRUE, TRUE);

        $fileConfig = array(
            'base_url'    => $ci->config->item('base_url', 'wawabot'),
            'api_key'     => $ci->config->item('api_key', 'wawabot'),
            'account_id'  => $ci->config->item('account_id', 'wawabot'),
            'timeout'     => $ci->config->item('timeout', 'wawabot'),
        );
        $fileConfig = array_filter($fileConfig, function ($v) {
            return $v !== NULL && $v !== '';
        });

        $config = array_merge($fileConfig, $config);

        if ( ! empty($config['base_url'])) {
            $this->baseUrl = rtrim($config['base_url'], '/') . '/';
        }

        if ( ! empty($config['api_key'])) {
            $this->apiKey = $config['api_key'];
        }

        if ( ! empty($config['account_id'])) {
            $this->accountId = $config['account_id'];
        }

        if (isset($config['timeout'])) {
            $this->timeout = (int) $config['timeout'];
        }
    }

    /**
     * @param string $apiKey
     * @return $this
     */
    public function setApiKey($apiKey)
    {
        $this->apiKey = (string) $apiKey;
        return $this;
    }

    /**
     * @param string $accountId
     * @return $this
     */
    public function setAccountId($accountId)
    {
        $this->accountId = (string) $accountId;
        return $this;
    }

    /**
     * POST /accounts/{id}/start — mulai sesi & siap scan QR
     */
    public function start()
    {
        return $this->request('POST', $this->accountPath('start'));
    }

    /**
     * GET /accounts/{id}/session — status sesi
     */
    public function session()
    {
        return $this->request('GET', $this->accountPath('session'));
    }

    /**
     * GET /accounts/{id}/qr — ambil QR code
     *
     * @param bool $isHtml true = response HTML, false = JSON/base64
     */
    public function getQr($isHtml = FALSE)
    {
        return $this->request('GET', $this->accountPath('qr'), array(
            'query' => array('ishtml' => $isHtml ? 'true' : 'false'),
        ));
    }

    /**
     * GET /info-me — cek nomor & status login
     */
    public function infoMe()
    {
        return $this->request('GET', 'info-me');
    }

    /**
     * POST /accounts/{id}/send — kirim pesan teks
     *
     * @param string $to   Nomor tujuan (628xxx)
     * @param string $text Isi pesan
     */
    public function sendText($to, $text)
    {
        return $this->request('POST', $this->accountPath('send'), array(
            'json' => array(
                'to'   => $to,
                'text' => $text,
            ),
        ));
    }

    /**
     * POST /accounts/{id}/send-media — kirim gambar/file
     *
     * @param string      $to       Nomor tujuan
     * @param string      $filePath Path file di server (absolute atau relative)
     * @param string|null $caption  Caption opsional
     * @param string|null $mimeType MIME type; otomatis dari file jika null
     */
    public function sendMedia($to, $filePath, $caption = NULL, $mimeType = NULL)
    {
        if ( ! is_readable($filePath)) {
            return $this->errorResponse('File tidak ditemukan atau tidak bisa dibaca: ' . $filePath);
        }

        if ($mimeType === NULL) {
            $mimeType = $this->guessMimeType($filePath);
        }

        $fields = array(
            'to'   => $to,
            'file' => new CURLFile($filePath, $mimeType, basename($filePath)),
        );

        if ($caption !== NULL && $caption !== '') {
            $fields['caption'] = $caption;
        }

        return $this->request('POST', $this->accountPath('send-media'), array(
            'multipart' => $fields,
        ));
    }

    /**
     * GET /accounts/{id}/lookup — cek nomor terdaftar di WA
     *
     * @param string $to Nomor yang dicek
     */
    public function lookup($to)
    {
        return $this->request('GET', $this->accountPath('lookup'), array(
            'query' => array('to' => $to),
        ));
    }

    /**
     * POST /accounts/{id}/logout — putus sesi
     */
    public function logout()
    {
        return $this->request('POST', $this->accountPath('logout'));
    }

    // -------------------------------------------------------------------------
    // HTTP
    // -------------------------------------------------------------------------

    /**
     * @param string $method GET|POST|...
     * @param string $path   Path relatif tanpa leading slash
     * @param array  $options query|json|multipart|headers|body
     */
    protected function request($method, $path, array $options = array())
    {
        if ($this->apiKey === '') {
            return $this->errorResponse('api_key belum di-set. Isi di config/wawabot.php atau saat load library.');
        }

        if ($this->needsAccountId($path) && $this->accountId === '') {
            return $this->errorResponse('account_id belum di-set. Isi di config/wawabot.php atau saat load library.');
        }

        $url = $this->baseUrl . ltrim($path, '/');

        if ( ! empty($options['query']) && is_array($options['query'])) {
            $url .= '?' . http_build_query($options['query']);
        }

        $ch = curl_init($url);
        if ($ch === FALSE) {
            return $this->errorResponse('Gagal inisialisasi cURL');
        }

        $headers = array(
            'accept: application/json',
            'x-api-key: ' . $this->apiKey,
        );

        if ( ! empty($options['headers']) && is_array($options['headers'])) {
            $headers = array_merge($headers, $options['headers']);
        }

        $curlOpts = array(
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_RETURNTRANSFER => TRUE,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_HTTPHEADER     => $headers,
        );

        if (isset($options['json'])) {
            $body = json_encode($options['json']);
            $headers[] = 'Content-Type: application/json';
            $curlOpts[CURLOPT_HTTPHEADER] = $headers;
            $curlOpts[CURLOPT_POSTFIELDS] = $body;
        } elseif (isset($options['multipart'])) {
            $curlOpts[CURLOPT_POSTFIELDS] = $options['multipart'];
        } elseif (array_key_exists('body', $options)) {
            $curlOpts[CURLOPT_POSTFIELDS] = $options['body'];
        } elseif (strtoupper($method) === 'POST') {
            $curlOpts[CURLOPT_POSTFIELDS] = '';
        }

        curl_setopt_array($ch, $curlOpts);

        $raw      = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($raw === FALSE) {
            return $this->errorResponse('cURL error: ' . $curlErr, $httpCode);
        }

        $decoded = json_decode($raw, TRUE);
        $isJson  = json_last_error() === JSON_ERROR_NONE;

        return array(
            'success'   => $httpCode >= 200 && $httpCode < 300,
            'http_code' => $httpCode,
            'data'      => $isJson ? $decoded : $raw,
            'raw'       => $raw,
        );
    }

    /**
     * @param string $suffix start|session|qr|send|...
     */
    protected function accountPath($suffix)
    {
        return 'accounts/' . rawurlencode($this->accountId) . '/' . ltrim($suffix, '/');
    }

    /**
     * @param string $path
     */
    protected function needsAccountId($path)
    {
        return strpos($path, 'accounts/') === 0;
    }

    /**
     * @param string $filePath
     */
    protected function guessMimeType($filePath)
    {
        if (function_exists('mime_content_type')) {
            $mime = @mime_content_type($filePath);
            if ($mime) {
                return $mime;
            }
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $map = array(
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'pdf'  => 'application/pdf',
            'mp4'  => 'video/mp4',
            'mp3'  => 'audio/mpeg',
            'ogg'  => 'audio/ogg',
        );

        return isset($map[$ext]) ? $map[$ext] : 'application/octet-stream';
    }

    /**
     * @param string   $message
     * @param int|null $httpCode
     */
    protected function errorResponse($message, $httpCode = NULL)
    {
        return array(
            'success'   => FALSE,
            'http_code' => $httpCode,
            'data'      => array('error' => $message),
            'raw'       => $message,
        );
    }
}
