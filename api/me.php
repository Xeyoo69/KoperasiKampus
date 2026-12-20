<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

api_start(['GET']);
ok(current_user());
