<?php
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
   'success' => true,
   'message' => 'Bato MDRRMO API is running.'
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);