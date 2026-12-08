<?php
/**
 * Health check endpoint untuk Render.com
 */
header('Content-Type: application/json; charset=utf-8');
http_response_code(200);
echo json_encode(['status' => 'ok', 'app' => 'klacomputer-kediri']);
