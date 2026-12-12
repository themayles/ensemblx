<?php

namespace App\Support;

use App\Enums\Instrument;
use App\Models\Membership;
use App\Models\ProfilePhrase;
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
     * What each sentence is for, and the details it must mention.
     *
     * @var array<string, array{label: string, needs: list<string>, may: list<string>}>
     */
    public const SENTENCES = [
        'intro' => ['label' => 'Hello, when there is no town', 'needs' => [':name'], 'may' => []],
        'intro_town' => ['label' => 'Hello, with their town', 'needs' => [':name', ':town'], 'may' => []],
        'one_instrument' => ['label' => 'One instrument', 'needs' => [':main'], 'may' => []],
        'instruments' => ['label' => 'More than one instrument', 'needs' => [':main', ':others'], 'may' => []],
        'fun_fact' => ['label' => 'Fun fact', 'needs' => [':fact'], 'may' => []],
        'birthday_star_sign' => ['label' => 'Birthday and star sign', 'needs' => [':birthday', ':sign'], 'may' => []],
        'birthday' => ['label' => 'Birthday, with the star sign hidden', 'needs' => [':birthday'], 'may' => []],
        'star_sign' => ['label' => 'Star sign, with the birthday hidden', 'needs' => [':sign'], 'may' => []],
        'phone' => ['label' => 'Phone', 'needs' => [':phone'], 'may' => [':ensemble']],
    ];

    /**
     * The wording the app starts with, before the super admin changes it.
     *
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
        'birthday_star_sign' => [
            'My birthday is :birthday, so my star sign is :sign.',
            'I celebrate on :birthday. Star sign? :sign, of course.',
            'Cake on :birthday, please. My star sign is :sign, if you\'re wondering.',
            'Mark :birthday in your diary. That makes my star sign :sign.',
        ],
        'birthday' => [
            'My birthday is :birthday.',
            'I celebrate my birthday on :birthday.',
            'Cake on :birthday, please. It\'s my birthday.',
            'Mark :birthday in your diary. It\'s my birthday.',
        ],
        'star_sign' => [
            'My star sign is :sign.',
            'Star sign? :sign, of course.',
            'I\'m told my star sign is :sign.',
            'If you\'re into star signs, mine is :sign.',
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
        $phrases = self::phrases();
        $say = fn (string $key, array $values) => self::say($phrases[$key], $membership, $key, $values);

        $name = e($membership->user->first_name);
        $sentences = [];

        $sentences['intro'] = filled($membership->town)
            ? $say('intro_town', [':name' => $name, ':town' => e($membership->town)])
            : $say('intro', [':name' => $name]);

        $instruments = array_map(fn (Instrument $i) => e($membership->instrumentName($i)), $membership->instrumentList());

        if (count($instruments) === 1) {
            $sentences['instruments'] = $say('one_instrument', [':main' => $instruments[0]]);
        } elseif (count($instruments) > 1) {
            $main = array_shift($instruments);
            $sentences['instruments'] = $say('instruments', [':main' => $main, ':others' => self::andList($instruments)]);
        }

        if (filled($membership->fun_fact)) {
            $sentences['fun_fact'] = $say('fun_fact', [':fact' => e($membership->fun_fact)]);
        }

        $user = $membership->user;
        $birthday = $user->hide_birthday ? null : $user->birthdayLabel();
        $sign = $user->hide_star_sign ? null : $user->starSign()?->label();

        if ($birthday !== null && $sign !== null) {
            $sentences['birthday'] = $say('birthday_star_sign', [':birthday' => e($birthday), ':sign' => e($sign)]);
        } elseif ($birthday !== null) {
            $sentences['birthday'] = $say('birthday', [':birthday' => e($birthday)]);
        } elseif ($sign !== null) {
            $sentences['birthday'] = $say('star_sign', [':sign' => e($sign)]);
        }

        if (filled($membership->phone)) {
            $link = '<a href="tel:'.e(preg_replace('/[^0-9+]/', '', $membership->phone)).'" class="font-semibold text-accent-content underline decoration-accent/40 underline-offset-4 hover:decoration-current">'.e($membership->phone).'</a>';
            $sentences['phone'] = $say('phone', [':phone' => $link, ':ensemble' => e($ensembleWord)]);
        }

        return array_values($sentences);
    }

    /**
     * Every sentence's wording: the super admin's where changed, otherwise the defaults.
     *
     * @return array<string, list<string>>
     */
    public static function phrases(): array
    {
        $changed = ProfilePhrase::query()->pluck('phrases', 'key')->all();
        $phrases = self::PHRASES;

        foreach ($changed as $key => $list) {
            if (isset($phrases[$key]) && is_array($list) && $list !== []) {
                $phrases[$key] = array_values($list);
            }
        }

        return $phrases;
    }

    /**
     * Which of the ways of saying something this person gets.
     */
    public static function variant(Membership $membership, string $key, int $count = 0): int
    {
        return crc32($membership->id.':'.$key) % max(1, $count ?: count(self::PHRASES[$key]));
    }

    /**
     * @param  list<string>  $options
     * @param  array<string, string>  $values  already escaped
     */
    private static function say(array $options, Membership $membership, string $key, array $values): HtmlString
    {
        $phrase = e(__($options[self::variant($membership, $key, count($options))]));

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
