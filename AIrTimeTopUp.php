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

    // Parse incoming JSON payload
    $input = file_get_contents('php://input');
    $payload = json_decode($input, true);

    if (!$payload || !is_array($payload)) {
        $logger->log("Invalid or missing payload");
        http_response_code(400);
        echo json_encode(['error' => 'Invalid or missing JSON payload']);
        exit;
    }

    // Validate required fields
    if (empty($payload['MSISDN'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing MSISDN field']);
        exit;
    }
    if (empty($payload['amount'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing amount field']);
        exit;
    }

    $logger->log("Payload received: " . json_encode($payload));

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

    $authResponse = $httpClient->request('POST', $authEndpoint, $authData, [
        'Content-Type' => 'application/json',
        'Accept'       => 'application/json'
    ]);

    $logger->log("Auth Response Status: {$authResponse['statusCode']}");
    $logger->log("Auth Response Body: {$authResponse['body']}");

    $authJson = $authResponse['json'] ?? json_decode($authResponse['body'], true);

    if (empty($authJson['token'])) {
        $logger->log("Authentication failed - token missing");
        http_response_code(401);
        echo json_encode(['error' => 'Authentication failed, token missing']);
        exit;
    }

    // remove redundant Bearer if any
      $token = str_replace('Bearer ', '', $authJson['token']); 
    $logger->log("Token received successfully: {$token}");

    // -----------------------------
    // Step 4: Airtime Top-up
    // -----------------------------
    $topupEndpoint = 'airtime-topup';
    $headers = [
        'Authorization' => 'Bearer ' . $token,
        'Content-Type'  => 'application/json',
        'Accept'        => 'application/json',
    ];

    $logger->log("Sending Airtime Top-up request... Endpoint: {$topupEndpoint}");
    $logger->log("Top-up payload: " . json_encode($payload));
    $logger->log("Top-up headers: " . json_encode($headers));

    $topupResponse = $httpClient->request('POST', $topupEndpoint, $payload, $headers);

    $statusCode   = $topupResponse['statusCode'];
    $responseBody = $topupResponse['body'];
    $logger->log("Top-up Response Status: {$statusCode}");
    $logger->log("Top-up Response Body: {$responseBody}");

    // -----------------------------
    // Step 5: Return Response
    // -----------------------------
    http_response_code($statusCode);
    echo $responseBody;

} catch (Exception $e) {
    if (isset($logger)) {
        $logger->log("Exception caught: " . $e->getMessage());
    }
    http_response_code(500);
    echo json_encode([
        'error'   => 'Internal server error',
        'message' => $e->getMessage(),
    ]);
}
