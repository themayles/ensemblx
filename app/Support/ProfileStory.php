<?php

namespace App\Support;

use App\Enums\Instrument;
use App\Models\Membership;
use Illuminate\Support\HtmlString;

/**
 * Turns a profile into a short, friendly note in the person's own voice.
 *
 * Each sentence has a few ways of saying it. The choice comes from the
 * membership, so a profile always reads the same way, while different
 * people read a little differently. Empty fields are simply left out.
 */
class ProfileStory
{
    /**
     * @var array<string, list<string>>
     */
    public const PHRASES = [
        'intro' => [
            'Hi, I\'m :name.',
            'Hello! I\'m :name.',
            'G\'day, I\'m :name.',
            'Hey there, :name here.',
        ],
        'intro_town' => [
            'Hi, I\'m :name and I live in :town.',
            'Hello! I\'m :name, and I call :town home.',
            'G\'day, I\'m :name. You\'ll find me in :town.',
            'Hey there, :name here, from :town.',
        ],
        'one_instrument' => [
            'My instrument is :main.',
            'You\'ll find me on :main.',
            'My instrument of choice is :main.',
            'Music wise, it\'s :main for me.',
        ],
        'instruments' => [
            'Mostly I\'m on :main, but I also play :others.',
            'My main instrument is :main, and I also play :others.',
            'You\'ll usually find me on :main. I can also cover :others.',
            ':main is my main thing, with :others on the side.',
        ],
        'fun_fact' => [
            'A fun fact about me: :fact',
            'Here\'s something you might not know: :fact',
            'Fun fact: :fact',
            'A little something about me: :fact',
        ],
        'phone' => [
            'Oh, and if you need it, my number is :phone, but please don\'t share it with others.',
            'If you need to reach me, call or text :phone. Please keep it within the :ensemble.',
            'My number is :phone if you need it. Please don\'t pass it on.',
            'Need me? Ring :phone, but keep it between us, please.',
        ],
    ];

    /**
     * The sentences, in order, ready to print. Every value is escaped.
     *
     * @return list<HtmlString>
     */
    public static function for(Membership $membership, string $ensembleWord): array
    {
        $name = e($membership->user->first_name);
        $sentences = [];

        $sentences['intro'] = filled($membership->town)
            ? self::say($membership, 'intro_town', [':name' => $name, ':town' => e($membership->town)])
            : self::say($membership, 'intro', [':name' => $name]);

        $instruments = array_map(fn (Instrument $i) => e($membership->instrumentName($i)), $membership->instrumentList());

        if (count($instruments) === 1) {
            $sentences['instruments'] = self::say($membership, 'one_instrument', [':main' => $instruments[0]]);
        } elseif (count($instruments) > 1) {
            $main = array_shift($instruments);
            $sentences['instruments'] = self::say($membership, 'instruments', [':main' => $main, ':others' => self::andList($instruments)]);
        }

        if (filled($membership->fun_fact)) {
            $sentences['fun_fact'] = self::say($membership, 'fun_fact', [':fact' => e($membership->fun_fact)]);
        }

        if (filled($membership->phone)) {
            $link = '<a href="tel:'.e(preg_replace('/[^0-9+]/', '', $membership->phone)).'" class="font-semibold text-accent-content underline decoration-accent/40 underline-offset-4 hover:decoration-current">'.e($membership->phone).'</a>';
            $sentences['phone'] = self::say($membership, 'phone', [':phone' => $link, ':ensemble' => e($ensembleWord)]);
        }

        return array_values($sentences);
    }

    /**
     * Which of the ways of saying something this person gets.
     */
    public static function variant(Membership $membership, string $key): int
    {
        return crc32($membership->id.':'.$key) % count(self::PHRASES[$key]);
    }

    /**
     * @param  array<string, string>  $values  already escaped
     */
    private static function say(Membership $membership, string $key, array $values): HtmlString
    {
        $phrase = e(__(self::PHRASES[$key][self::variant($membership, $key)]));

        return new HtmlString(strtr($phrase, $values));
    }

    /**
     * "A", "A and B", "A, B and C".
     *
     * @param  list<string>  $items
     */
    private static function andList(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items).' '.__('and').' '.$last;
    }
}
