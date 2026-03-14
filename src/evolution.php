<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/logger.php';

function evolutionRequest(string $method, string $endpoint, array $body = []): array {
    $baseUrl = rtrim(getSetting('evolution_url'), '/');
    $apiKey  = decryptValue(getSetting('evolution_apikey'));

    if (empty($baseUrl) || empty($apiKey)) {
        return ['success' => false, 'error' => 'Evolution API nao configurada'];
    }

    $url = $baseUrl . $endpoint;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'apikey: ' . $apiKey,
        ],
    ]);

    if (!empty($body)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($error) {
        writeLog('ERROR', 'cURL error ao chamar Evolution API', ['error' => $error, 'url' => $url]);
        return ['success' => false, 'error' => $error];
    }

    $decoded = json_decode($response, true);
    $success = $httpCode >= 200 && $httpCode < 300;

    if (!$success) {
        writeLog('ERROR', 'Evolution API retornou erro', ['code' => $httpCode, 'response' => $response]);
    }

    return ['success' => $success, 'code' => $httpCode, 'data' => $decoded];
}

function sendWhatsAppMessage(string $phone, string $message): array {
    $instance = getSetting('evolution_instance', 'webhook');

    // Normalizar numero: apenas digitos, com codigo do pais
    $phone = preg_replace('/\D/', '', $phone);

    $result = evolutionRequest('POST', "/message/sendText/$instance", [
        'number'  => $phone,
        'text'    => $message,
    ]);

    if ($result['success']) {
        writeLog('INFO', 'Mensagem enviada com sucesso', ['phone' => $phone]);
    }

    return $result;
}

function getInstanceStatus(): array {
    $instance = getSetting('evolution_instance', 'webhook');
    return evolutionRequest('GET', "/instance/connectionState/$instance");
}

function getQRCode(): array {
    $instance = getSetting('evolution_instance', 'webhook');

    // Tentar conectar instancia se nao existir
    evolutionRequest('POST', "/instance/create", [
        'instanceName' => $instance,
        'qrcode'       => true,
    ]);

    return evolutionRequest('GET', "/instance/connect/$instance");
}
