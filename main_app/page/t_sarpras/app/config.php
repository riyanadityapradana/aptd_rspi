<?php
declare(strict_types=1);

function sarpras_sync_flag(array $fileValues, string $default = '0'): string {
    // A module-specific override, including an explicit 0, takes precedence.
    foreach (['SARPRAS_SYNC_ENABLED', 'SIMRS_SYNC_ENABLED'] as $key) {
        $value = getenv($key);
        if ($value !== false) return $value;
        if (array_key_exists($key, $fileValues)) return (string) $fileValues[$key];
    }
    return $default;
}
