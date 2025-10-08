<?php

class HttpClient
{
    private array $config;
    private Logger $logger;

    public function __construct(array $config, Logger $logger)
    {
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * Core HTTP request method
     */
    public function request(string $method, string $endpoint, array $params = [], array $headers = []): array
    {
        $ch = null;
        try {
            // Validate base URL
            if (empty($this->config['base_url'])) {
                throw new RuntimeException("Base URL not configured");
            }

            // Build full URL
            $url = rtrim($this->config['base_url'], '/');
            if (!empty($endpoint)) {
                $url .= '/' . ltrim($endpoint, '/');
            }

            // Handle GET query parameters
            if (strtoupper($method) === 'GET' && !empty($params)) {
                $queryParts = [];
                foreach ($params as $key => $value) {
                    $queryParts[] = $key . '=' . rawurlencode($value);
                }
                $url .= '?' . implode('&', $queryParts);
            }

            $this->logger->log("Request: {$method} {$url}");

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);

            // Handle POST with JSON
            if (strtoupper($method) === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                $jsonPayload = json_encode($params);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
                $this->logger->log("POST payload JSON: " . $jsonPayload);

                if (!isset($headers['Content-Type'])) {
                    $headers['Content-Type'] = 'application/json';
                }
            }

            // Format headers
            if (!empty($headers)) {
                $formattedHeaders = [];
                foreach ($headers as $k => $v) {
                    $formattedHeaders[] = "{$k}: {$v}";
                }
                curl_setopt($ch, CURLOPT_HTTPHEADER, $formattedHeaders);
                $this->logger->log("Request headers: " . json_encode($headers));
            }

            // Execute request
            $response = curl_exec($ch);

            if ($response === false) {
                $error = curl_error($ch);
                $this->logger->log("CURL error: {$error}");
                throw new RuntimeException("CURL error: " . $error);
            }

            // Separate headers and body
            $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $responseHeaders = substr($response, 0, $headerSize);
            $responseBody = substr($response, $headerSize);
            $decodedBody = json_decode($responseBody, true);
            $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            $this->logger->log("Response Status: {$statusCode}");
            $this->logger->log("Response Headers: " . json_encode($this->parseResponseHeaders($responseHeaders)));
            $this->logger->log("Response Body: {$responseBody}");

            curl_close($ch);

            return [
                'statusCode' => $statusCode,
                'headers'    => $this->parseResponseHeaders($responseHeaders),
                'body'       => $responseBody,
                'json'       => $decodedBody,
            ];

        } catch (Exception $e) {
            if ($ch !== null) {
                curl_close($ch);
            }
            $this->logger->log("Exception in HTTP request: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Parse response headers string into associative array
     */
    private function parseResponseHeaders(string $headerString): array
    {
        $headers = [];
        foreach (explode("\r\n", $headerString) as $line) {
            if (strpos($line, ':') !== false) {
                [$key, $value] = explode(':', $line, 2);
                $headers[trim($key)] = trim($value);
            }
        }
        return $headers;
    }

    /**
     * Convenience GET
     */
    public function get(string $endpoint, array $params = []): array
    {
        return $this->request('GET', $endpoint, $params);
    }

    /**
     * Convenience POST
     */
    public function post(string $endpoint, array $params = [], array $headers = []): array
    {
        return $this->request('POST', $endpoint, $params, $headers);
    }
}
