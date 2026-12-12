<?php

namespace App\Enums;

/**
 * The twelve star signs, worked out from a birthday using the usual (tropical) dates.
 */
enum StarSign: string
{
    case Capricorn = 'capricorn';
    case Aquarius = 'aquarius';
    case Pisces = 'pisces';
    case Aries = 'aries';
    case Taurus = 'taurus';
    case Gemini = 'gemini';
    case Cancer = 'cancer';
    case Leo = 'leo';
    case Virgo = 'virgo';
    case Libra = 'libra';
    case Scorpio = 'scorpio';
    case Sagittarius = 'sagittarius';

    /**
     * The first day of each sign, as [month, day], in calendar order.
     *
     * @var array<string, array{int, int}>
     */
    private const STARTS = [
        'aquarius' => [1, 20],
        'pisces' => [2, 19],
        'aries' => [3, 21],
        'taurus' => [4, 20],
        'gemini' => [5, 21],
        'cancer' => [6, 21],
        'leo' => [7, 23],
        'virgo' => [8, 23],
        'libra' => [9, 23],
        'scorpio' => [10, 23],
        'sagittarius' => [11, 22],
        'capricorn' => [12, 22],
    ];

    /**
     * The sign for a day and month. Anything before 20 January is Capricorn.
     */
    public static function fromBirthday(int $day, int $month): self
    {
        $sign = self::Capricorn;

        foreach (self::STARTS as $value => [$startMonth, $startDay]) {
            if ($month > $startMonth || ($month === $startMonth && $day >= $startDay)) {
                $sign = self::from($value);
            }
        }

        return $sign;
    }

    /**
     * The name people see, such as "Sagittarius".
     */
    public function label(): string
    {
        return __(ucfirst($this->value));
    }
}
