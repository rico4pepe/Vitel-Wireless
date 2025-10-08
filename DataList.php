<?php

require_once 'Logger.php';
require_once 'HttpClient.php';

header('Content-Type: application/json');

try {
    // Load config and initialize dependencies
    $config = require 'config.php';
    $logger = new Logger();
    $httpClient = new HttpClient($config, $logger);

    // Allow only POST requests
    $method = $_SERVER['REQUEST_METHOD'];
    $logger->log("Incoming {$method} request");

    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Only POST method allowed']);
        exit;
    }

    /**
     * Step 1: Authenticate to get Bearer token
     */
    $authEndpoint = 'client-login';
    $authData = [
        'clientName' => $config['clientName'],
        'password'   => $config['password'],
    ];

    $logger->log("Authenticating with Vitel API... Endpoint: {$authEndpoint}");
    $logger->log("POST payload JSON: " . json_encode($authData));

    $authResponse = $httpClient->post($authEndpoint, $authData);
    $logger->log("Auth Response Status: {$authResponse['statusCode']}");
    $logger->log("Auth Response Body: {$authResponse['body']}");

    $authJson = $authResponse['json'] ?? json_decode($authResponse['body'], true);

    if (empty($authJson['token'])) {
        $logger->log("Missing token in authentication response");
        http_response_code(401);
        echo json_encode(['error' => 'Missing token in authentication response']);
        exit;
    }

    // remove redundant Bearer if any
    $token = str_replace('Bearer ', '', $authJson['token']); 
    $logger->log("Token received successfully: {$token}");

    /**
     * Step 2: Fetch Data Bundles
     */
    $dataEndpoint = 'data-bundle-lists';
    $headers = [
        'Authorization' => "Bearer {$token}",
        'Content-Type'  => 'application/json',
        'Accept'        => 'application/json',
    ];

    $logger->log("Fetching Data Bundle List... Endpoint: {$dataEndpoint}");
    $logger->log("Request headers: " . json_encode($headers));

    $dataResponse = $httpClient->request('POST', $dataEndpoint, [], $headers);

    $statusCode   = $dataResponse['statusCode'];
    $responseBody = $dataResponse['body'];
    $dataJson     = $dataResponse['json'];

    $logger->log("Data List Response Status: {$statusCode}");
    $logger->log("Data List Response Body: {$responseBody}");

    /**
     * Step 3: Return the response to client
     */
    http_response_code($statusCode);
    echo $responseBody;

} catch (Exception $e) {
    if (isset($logger)) {
        $logger->log("Exception: " . $e->getMessage());
    }

    http_response_code(500);
    echo json_encode([
        'error'   => 'Internal server error',
        'message' => $e->getMessage(),
    ]);
}
