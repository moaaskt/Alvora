<?php

namespace App\Services;

use App\Models\PlatformSetting;

/**
 * Fase 12 — interruptores e tetos do motor de evasão, editáveis no admin
 * sem deploy. Padrões seguros: automático ligado nos dois contextos.
 */
class EvasionSettingsService
{
    public const KEY = 'evasion';

    public function all(): array
    {
        $saved = PlatformSetting::getValue(self::KEY, []);

        return array_merge([
            'auto_corporate' => true,
            'auto_independent' => true,
            'daily_cap' => 500,
        ], is_array($saved) ? $saved : []);
    }

    public function autoEnabled(string $contextType): bool
    {
        $settings = $this->all();

        return $contextType === 'independent'
            ? (bool) $settings['auto_independent']
            : (bool) $settings['auto_corporate'];
    }

    public function dailyCap(): int
    {
        return max(0, (int) $this->all()['daily_cap']);
    }

    public function save(array $values): void
    {
        PlatformSetting::putValue(self::KEY, array_merge($this->all(), $values));
    }
}
