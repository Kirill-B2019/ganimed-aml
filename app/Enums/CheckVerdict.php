<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Enums;

enum CheckVerdict: string
{
    case Clear = 'clear';
    case Manual = 'manual';
    case Review = 'review';
    case Block = 'block';

    public function label(): string
    {
        return __('aml.verdicts.'.$this->value);
    }

    public function css(): string
    {
        return match ($this) {
            self::Clear, self::Manual => 'ui-badge-teal',
            self::Review => 'ui-badge-amber',
            self::Block => 'ui-badge-rose',
        };
    }

    public function isClearLike(): bool
    {
        return $this === self::Clear || $this === self::Manual;
    }

    /**
     * @return list<self>
     */
    public static function clearLike(): array
    {
        return [self::Clear, self::Manual];
    }
}
