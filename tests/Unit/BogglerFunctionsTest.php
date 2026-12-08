<?php

use function Bojler\{
    acknowledgement_reaction,
    current_emoji_version,
    progress_bar
};
use Bojler\{
    ConfigHandler,
    GameStatus
};

use phpmock\mockery\PHPMockery;

describe('acknowledgement_reaction', function (): void {
    it('detects short words correctly', function (): void {
        $short_words = ['alma', 'béka', 'e-mail', 'Fuß', 'naïve'];
        foreach ($short_words as $current_word) {
            $result = acknowledgement_reaction($current_word);
            expect($result)->toBe('👍');
        }
    });

    it('detects intermediate (6, 7, 8) length words correctly', function (): void {
        $intermediate_words = ['szavak', 'lebzsel', 'doesn\'t', 'túlélőit']; # NOTE: the apostrophe is not stripped
        foreach ($intermediate_words as $current_word) {
            $result = acknowledgement_reaction($current_word);
            expect($result)->toBe('🎉');
        }
    });

    it('detects advanced (9) length words correctly', function (): void {
        $advanced_words = ['kilencven', 'lassított', 'lassít-ott', 'Aalfänger', 'Zytologie'];
        foreach ($advanced_words as $current_word) {
            $result = acknowledgement_reaction($current_word);
            expect($result)->toBe('🤯');
        }
    });

    it('detects long words correctly', function (): void {
        $long_words = ['érelmeszesedés', 'árvíztűrő tükörfúrógép'];
        foreach ($long_words as $current_word) {
            $result = acknowledgement_reaction($current_word);
            expect($result)->toBe('💯');
        }
    });
});


describe('progress_bar', function (): void {
    function hack_end_amount(mixed $game_status_mock, int $end_amount): void
    {
        $reflection = new ReflectionClass($game_status_mock);
        $property = $reflection->getProperty('end_amount');
        $property->setValue($game_status_mock, $end_amount);
    }

    $emoji_scales = ['🤾‍♀️🥇', '🥚🐣🐥', '📖🇩🇪', '🥖🇫🇷', '🎨🏞️', '🎲🔠', '☁️🌥️⛅🌤️☀️'];
    $first_symbols = ['🤾‍♀️', '🥚', '📖', '🥖', '🎨', '🎲', '☁️'];
    $last_symbols = ['🥇', '🐥', '🇩🇪', '🇫🇷', '🏞️', '🔠', '☀️'];

    $config_handler = new ConfigHandler();

    test('100 = word limit < found approved words', function () use ($config_handler, $emoji_scales, $last_symbols): void {
        $expected_emoji_count = 10;

        $mocked_status = Mockery::mock(GameStatus::class);
        hack_end_amount($mocked_status, 100);
        $mocked_status->shouldReceive('getApprovedAmount')->andReturn(252);

        foreach (array_map(null, $emoji_scales, $last_symbols) as [$current_scale, $current_symbol]) {
            /** @phpstan-ignore argument.type */
            $result = progress_bar($config_handler, $mocked_status, $current_scale);
            expect($result)->toBe(str_repeat($current_symbol, $expected_emoji_count));
        }
    });

    test('0 = found approved words < word limit = 123', function () use ($config_handler, $emoji_scales, $first_symbols): void {
        $expected_emoji_count = 13;

        $mocked_status = Mockery::mock(GameStatus::class);
        hack_end_amount($mocked_status, 123);
        $mocked_status->shouldReceive('getApprovedAmount')->andReturn(0);

        foreach (array_map(null, $emoji_scales, $first_symbols) as [$current_scale, $current_symbol]) {
            /** @phpstan-ignore argument.type */
            $result = progress_bar($config_handler, $mocked_status, $current_scale);
            expect($result)->toBe(str_repeat($current_symbol, $expected_emoji_count));
        }
    });

    test('42 = found approved words < word limit = 53', function () use ($config_handler, $emoji_scales, $first_symbols, $last_symbols): void {
        $expected_full_emoji_count = 4;
        $expected_intermediate_emojis = ['🤾‍♀️', '🥚', '📖', '🥖', '🎨', '🎲', '☁️'];
        $expected_empty_emoji_count = 1;

        $mocked_status = Mockery::mock(GameStatus::class);
        hack_end_amount($mocked_status, 53);
        $mocked_status->shouldReceive('getApprovedAmount')->andReturn(42);

        foreach ($emoji_scales as $current_index => $current_scale) {
            /** @phpstan-ignore argument.type */
            $result = progress_bar($config_handler, $mocked_status, $current_scale);
            $expected = str_repeat($last_symbols[$current_index], $expected_full_emoji_count)
                . $expected_intermediate_emojis[$current_index]
                . str_repeat($first_symbols[$current_index], $expected_empty_emoji_count);
            expect($result)->toBe($expected);
        }
    });

    test('117 = found approved words < word limit = 118', function () use ($config_handler, $emoji_scales, $last_symbols): void {
        $expected_full_emoji_count = 11;
        $expected_intermediate_emojis = ['🤾‍♀️', '🐣', '📖', '🥖', '🎨', '🎲', '🌤️'];

        $mocked_status = Mockery::mock(GameStatus::class);
        hack_end_amount($mocked_status, 118);
        $mocked_status->shouldReceive('getApprovedAmount')->andReturn(117);

        foreach ($emoji_scales as $current_index => $current_scale) {
            /** @phpstan-ignore argument.type */
            $result = progress_bar($config_handler, $mocked_status, $current_scale);
            $expected = str_repeat($last_symbols[$current_index], $expected_full_emoji_count)
                . $expected_intermediate_emojis[$current_index];
            expect($result)->toBe($expected);
        }
    });

    test('104 = found approved words < word limit = 148', function () use ($config_handler, $emoji_scales, $first_symbols, $last_symbols): void {
        $expected_full_emoji_count = 10;
        $expected_intermediate_emojis = ['🤾‍♀️', '🥚', '📖', '🥖', '🎨', '🎲', '🌥️'];
        $expected_empty_emoji_count = 4;

        $mocked_status = Mockery::mock(GameStatus::class);
        hack_end_amount($mocked_status, 148);
        $mocked_status->shouldReceive('getApprovedAmount')->andReturn(104);

        foreach ($emoji_scales as $current_index => $current_scale) {
            /** @phpstan-ignore argument.type */
            $result = progress_bar($config_handler, $mocked_status, $current_scale);
            $expected = str_repeat($last_symbols[$current_index], $expected_full_emoji_count)
                . $expected_intermediate_emojis[$current_index]
                . str_repeat($first_symbols[$current_index], $expected_empty_emoji_count);
            expect($result)->toBe($expected);
        }
    });

    test('6 = found approved words < word limit = 47', function () use ($config_handler, $emoji_scales, $first_symbols): void {
        $expected_intermediate_emojis = ['🤾‍♀️', '🐣', '📖', '🥖', '🎨', '🎲', '⛅'];
        $expected_empty_emoji_count = 4;

        $mocked_status = Mockery::mock(GameStatus::class);
        hack_end_amount($mocked_status, 47);
        $mocked_status->shouldReceive('getApprovedAmount')->andReturn(6);

        foreach ($emoji_scales as $current_index => $current_scale) {
            /** @phpstan-ignore argument.type */
            $result = progress_bar($config_handler, $mocked_status, $current_scale);
            $expected = $expected_intermediate_emojis[$current_index]
                . str_repeat($first_symbols[$current_index], $expected_empty_emoji_count);
            expect($result)->toBe($expected);
        }
    });
});


describe('current_emoji_version', function(): void {
    $config_handler = new ConfigHandler();

    $test_data = [
        [
            'month_day_string' => '0213',
            'letters_sorted' => ['A', 'C', 'D', 'É', 'É', 'I', 'I', 'N', 'O', 'Ö', 'R', 'S', 'T', 'U', 'V', 'Y'],
            'expected_emoji_bar' => ['Egg edition', '🥚🐣🐥']
        ],
        [
            'month_day_string' => '0214',
            'letters_sorted' => ['A', 'C', 'D', 'É', 'É', 'I', 'I', 'N', 'O', 'Ö', 'R', 'S', 'T', 'U', 'V', 'Y'],
            'expected_emoji_bar' => ['Love letter edition', '✉️💌']
        ]
    ];

    foreach ($test_data as $current_test) {
        $letters_formatted = implode(' ', $current_test['letters_sorted']);
        $date_formatted = chunk_split($current_test['month_day_string'], 2, '.');
        test("letters $letters_formatted on day $date_formatted", function() use ($config_handler, $current_test): void {
            PHPMockery::mock('Bojler', 'date')->andReturn($current_test['month_day_string']);
            $mocked_status = Mockery::mock(GameStatus::class);
            $mocked_status->shouldReceive('lettersSorted')->andReturn($current_test['letters_sorted']);

            /** @phpstan-ignore argument.type */
            $result = current_emoji_version($config_handler, $mocked_status);

            expect($result)->toBe($current_test['expected_emoji_bar']);
        });
    }
});