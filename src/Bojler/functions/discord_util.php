<?php

namespace Bojler;

use Ragnarok\Fenrir\Discord;
use Ragnarok\Fenrir\Gateway\Events\MessageCreate;
use Ragnarok\Fenrir\Parts\Message;
use Ragnarok\Fenrir\Parts\User;
use Ragnarok\Fenrir\Rest\Helpers\Channel\EmbedBuilder;
use Ragnarok\Fenrir\Rest\Helpers\Channel\MessageBuilder;
use Ragnarok\Fenrir\Rest\Helpers\Emoji\EmojiBuilder;
use React\Promise\PromiseInterface;
use RuntimeException;

use function React\Async\await;

const MAX_GRAPHEME_NUMBER = 1500; # "2000 characters" but Discord for some unacceptable reason doesn't count graphemes here so the number goes lower...

function try_send_msg(Discord $discord, MessageCreate $ctx, string $content): bool
{
    $can_be_sent = grapheme_strlen($content) <= MAX_GRAPHEME_NUMBER;
    if ($can_be_sent) {
        await(message_send_same_channel($discord, $ctx, $content));
    }
    return $can_be_sent;
}

function hungarian_role(Discord $discord, MessageCreate $message): ?string
{
    $hungarian_roles = ['Beginner', 'Native speaker', 'Intermediate', 'Fluent', 'Advanced', 'Distant native'];
    $role_ids = $message->member->roles;
    foreach ($role_ids as $role_id) {
        $resolved_role = await($discord->rest->guild->getRole($message->guild_id, $role_id));
        foreach ($hungarian_roles as $hu_role_name) {
            if ($hu_role_name === $resolved_role->name) {
                return $hu_role_name;
            }
        }
    }
    return null;
}

function discord_specific_fields(Discord $discord, MessageCreate $message): array
{
    return [
        'name' => $message->author->username,
        'role' => hungarian_role($discord, $message),
        'server_name' => name_shortened($message->member->nick ?? $message->author->username)
    ];
}

function highscore_names(array $ids, PlayerHandler $player_handler): string
{
    if (count($ids) === 0) {
        return ' - ';
    }
    $names = [];
    foreach ($ids as $id) {
        array_push($names, $player_handler->player_dict[$id]['server_name'] ?? $player_handler->player_dict[$id]['name']);
    }
    return implode(', ', $names);
}


function on_podium(array $people, PlayerHandler $player_handler): string # TODO make this implementation nicer somehow
{
    switch (count($people)) {
        case 0:
            return '⬛⬛⬛';
        case 1:
            $personal_emoji = $player_handler->player_dict[$people[0]]['personal_emoji'];
            return "⬛{$personal_emoji}⬛";
        case 2:
            [$personal_emoji_first, $personal_emoji_second] = [
                $player_handler->player_dict[$people[0]]['personal_emoji'],
                $player_handler->player_dict[$people[1]]['personal_emoji'],
            ];
            return "{$personal_emoji_first}⬛{$personal_emoji_second}";
        case 3:
            [$personal_emoji_first, $personal_emoji_second, $personal_emoji_third] = [
                $player_handler->player_dict[$people[0]]['personal_emoji'],
                $player_handler->player_dict[$people[1]]['personal_emoji'],
                $player_handler->player_dict[$people[2]]['personal_emoji'],
            ];
            return "$personal_emoji_first$personal_emoji_second$personal_emoji_third";
        case 4:
            return '🧍🧑‍🤝‍🧑🧍';
        case 5:
            return '🧑‍🤝‍🧑🧍🧑‍🤝‍🧑';
        default:
            return '🧑‍🤝‍🧑🧑‍🤝‍🧑🧑‍🤝‍🧑';
    }
}


function game_highscore(GameStatus $status, PlayerHandler $player_handler): string
{
    $awards = $status->gameAwards();
    [$on_podium_first, $on_podium_second, $on_podium_third] = [
        on_podium($awards['First place'], $player_handler),
        on_podium($awards['Second place'], $player_handler),
        on_podium($awards['Third place'], $player_handler),
    ];
    [$highscore_names_first, $highscore_names_second, $highscore_names_third] = [
        highscore_names($awards['First place'], $player_handler),
        highscore_names($awards['Second place'], $player_handler),
        highscore_names($awards['Third place'], $player_handler),
    ];
    $most_solved_hints = highscore_names($awards['Most solved hints'], $player_handler);
    $best_beginner = highscore_names($awards['Best Beginner'], $player_handler);
    $message = <<<END
        ⬛⬛⬛{$on_podium_first}⬛⬛⬛⬛***HIGHSCORE***
        {$on_podium_second}🟨🟨🟨⬛⬛⬛⬛**1.** $highscore_names_first
        🟨🟨🟨🟨🟨🟨{$on_podium_third}⬛**2.** $highscore_names_second
        🟨🟨🟨🟨🟨🟨🟨🟨🟨⬛**3.** $highscore_names_third

        *Most Solved Hints:* \t$most_solved_hints
        *Hard-Working Beginner:* \t$best_beginner
        END;
    if (count($awards['Newcomer']) !== 0) {
        $newcomer_highscore_names = highscore_names($awards['Newcomer'], $player_handler);
        $message .= "\n*Newcomer of the day:* $newcomer_highscore_names";
    }
    return $message;
}

# the structure of the progress bar:
# - every emoji is worth [UNIT] words (*rounded up at the end so the last emoji might be worth less)
# - if the target number of words is reached: display all emojis "full" ("full" means: last stage on the scale)
# - otherwise:
# - in general, the progress bar consists of "full" emojis, "empty" emojis and one intermediate emoji inbetween
# - the first [N] emojis are "full emojis" (N is [FOUND WORDS] div [UNIT])
# - the worth of the next emoji is [CURRENT STEP SIZE] (generally [UNIT], might be less if it's
# the last emoji)
# - based on the actual completion ([FOUND WORDS] mod [UNIT]), we calculate the progress ratio (to the actual
# worth) for that emoji
# - we display the corresponding stage in the scale for that one intermediate emoji
# - we display the remaining emojis (if there are any) as "empty" (first stage on the scale)
function progress_bar(ConfigHandler $config, GameStatus $game_status, ?string $emoji_scale_str = null): string
{
    $unit_value = 10;
    $emoji_scale_str ??= current_emoji_version($config, $game_status)[1];
    $emoji_scale = grapheme_str_split($emoji_scale_str);
    if (count($emoji_scale) < 2) {
        echo 'Error in config. Not enough symbols for progress bar.';
        return '';
    }
    $progress_bar_length = (int) ceil($game_status->end_amount / $unit_value);
    if ($game_status->getApprovedAmount() >= $game_status->end_amount) {
        return str_repeat($emoji_scale[array_key_last($emoji_scale)], $progress_bar_length);
    }
    $full_emoji_number = intdiv($game_status->getApprovedAmount(), $unit_value);
    $progress_bar = str_repeat($emoji_scale[array_key_last($emoji_scale)], $full_emoji_number);
    $rest = $game_status->end_amount - $full_emoji_number * $unit_value;
    $current_step_size = min($rest, $unit_value);
    $progress_in_current_step = ($game_status->getApprovedAmount() % $unit_value) / $current_step_size;
    # it might seem like the variable above can be >= one but it can't:
    # the approved amount modulo the unit size can only be greater than the step size if there are
    # less words (to target amount) not yet covered by the full emojis than actually found words not
    # covered by the full emojis, which would mean the target number has been reached.
    # but we handled that as a separate case.
    $empty_emoji_number = $progress_bar_length - $full_emoji_number - 1;
    $progress_bar .= $emoji_scale[(int)($progress_in_current_step * (count($emoji_scale) - 1))];
    $progress_bar .= str_repeat($emoji_scale[0], $empty_emoji_number);
    return $progress_bar;
}

# emojis are retrieved in a deterministic way: (current date, sorted letters, emoji list) determine the value
# special dates have a unique emoji list to be used
# in general, the letters are hashed modulo the length of the emoji list, to obtain the index in the emoji list
function current_emoji_version(ConfigHandler $config, GameStatus $game): array
{
    $letter_list_sorted = $game->lettersSorted();
    $hash = md5(implode(' ', $letter_list_sorted));
    $date = date('md');
    $progress_bar_version = $config->getProgressBarVersion();
    $current_list = $progress_bar_version[$date] ?? $progress_bar_version['default'];
    return $current_list[gmp_intval(gmp_mod(gmp_init($hash, 16), count($current_list)))];
}

function acknowledgement_reaction(string $word): string
{
    $word_length = textual_length($word);
    return match (true) {
        $word_length >= 10 => '💯',
        $word_length === 9 => '🤯',
        $word_length > 5 => '🎉',
        default => '👍'
    };
}

function strikethrough(string $text): string
{
    return $text === '' ? '' : "~~$text~~";
}


function italic(string $text): string
{
    return $text === '' ? '' : "_{$text}_";
}

function get_translation(string $text, DictionaryType $dictionary, DatabaseHandler $db): ?string
{
    foreach ($db->translate($text, $dictionary) as $translation) {
        if (isset($translation)) {
            return $translation;
        }
    }
    return null;
}


# Fenrir convenience functions

function message_reply(Discord $discord, MessageCreate $ctx, string $content): PromiseInterface
{
    return $discord->rest->channel->createMessage(
        $ctx->channel_id,
        new MessageBuilder()->setReference($ctx->channel_id, $ctx->id, false, $ctx->guild_id)->setContent($content)
    );
}

function message_send_same_channel(Discord $discord, MessageCreate $ctx, string|EmbedBuilder $content, ?bool $isFileName = false): PromiseInterface
{
    $builder = new MessageBuilder();
    $builder = match (true) {
        is_string($content) && !$isFileName => $builder->setContent($content),
        is_string($content) && $isFileName => $builder->addFile(basename($content), file_get_contents($content)),
        $content instanceof EmbedBuilder => $builder->addEmbed($content),
        default => throw new RuntimeException('Invalid type for parameter $content.')
    };
    return $discord->rest->channel->createMessage($ctx->channel_id, $builder);
}

function message_react(Discord $discord, Message $ctx, string $reaction): PromiseInterface
{
    return $discord->rest->channel->createReaction($ctx->channel_id, $ctx->id, new EmojiBuilder()->setId($reaction));
}

function avatar_url(User $user): string
{
    return "https://cdn.discordapp.com/avatars/{$user->id}/{$user->avatar}.png";
}
