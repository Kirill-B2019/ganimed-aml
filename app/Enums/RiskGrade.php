<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Enums;

enum RiskGrade: string
{
    case Low = 'low';
    case Moderate = 'moderate';
    case Elevated = 'elevated';
    case High = 'high';
    case Critical = 'critical';

    public static function fromScore(int $score): self
    {
        return match (true) {
            $score <= 0 => self::Low,
            $score <= 34 => self::Moderate,
            $score <= 64 => self::Elevated,
            $score <= 89 => self::High,
            default => self::Critical,
        };
    }

    public function label(): string
    {
        return __('aml.risk_grades.'.$this->value);
    }

    public function range(): string
    {
        return __('aml.risk_grade_ranges.'.$this->value);
    }

    public function hint(): string
    {
        return __('aml.risk_grade_hints.'.$this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Low => 'success',
            self::Moderate => 'caution',
            self::Elevated => 'warning',
            self::High => 'severe',
            self::Critical => 'danger',
        };
    }

    public function css(): string
    {
        return match ($this) {
            self::Low => 'ui-badge-teal',
            self::Moderate => 'ui-badge-sky',
            self::Elevated => 'ui-badge-amber',
            self::High => 'ui-badge-purple',
            self::Critical => 'ui-badge-rose',
        };
    }

    public function swatch(): string
    {
        return match ($this) {
            self::Low => '#52b8aa',
            self::Moderate => '#6db4e0',
            self::Elevated => '#e8b640',
            self::High => '#967dff',
            self::Critical => '#f2635f',
        };
    }

    public function fill(): string
    {
        return match ($this) {
            self::Low => 'rgba(82, 184, 170, .12)',
            self::Moderate => 'rgba(109, 180, 224, .12)',
            self::Elevated => 'rgba(232, 182, 64, .12)',
            self::High => 'rgba(150, 125, 255, .12)',
            self::Critical => 'rgba(242, 99, 95, .12)',
        };
    }

    /**
     * @return list<array{key: string, label: string, range: string, hint: string, tone: string, swatch: string, fill: string}>
     */
    public static function legend(): array
    {
        $rows = [];
        foreach (self::cases() as $grade) {
            $rows[] = [
                'key' => $grade->value,
                'label' => $grade->label(),
                'range' => $grade->range(),
                'hint' => $grade->hint(),
                'tone' => $grade->tone(),
                'swatch' => $grade->swatch(),
                'fill' => $grade->fill(),
            ];
        }

        return $rows;
    }
}
