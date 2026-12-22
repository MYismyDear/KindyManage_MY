<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
echo json_encode(['status' => 'healthy', 'service' => 'kindymanage-public-web']);
