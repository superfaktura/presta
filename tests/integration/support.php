<?php
namespace SuperFaktura\PrestaShop\Infrastructure\PrestaShop;
function error_log(string $message): bool {
    $GLOBALS['fallback_logs'][] = $message;
    return true;
}
