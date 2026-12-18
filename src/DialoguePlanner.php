<?php

declare(strict_types=1);

namespace VezApi\Dialogue;

use InvalidArgumentException;
use LengthException;

/**
 * Build single-model dialogue requests in order. No network calls or account access.
 * All estimates use units of 0.0001 credit until the final decimal formatting step.
 */
final class DialoguePlanner
{
    public const TURBO = 'elevenlabs/text-to-speech-v4-turbo';
    public const V4 = 'elevenlabs/text-to-speech-v4';
    public const LIMIT = 10_000;

    /**
     * Each scene is a nonempty list of turns. Each turn has a local role and exact text.
     * Scene indices in the result start at zero. Pass only a job's request to the API.
     *
     * @param list<list<array{role:string,text:string}>> $scenes
     * @param array<string,string> $voices Local role to caller-supplied voice ID.
     * @return array{characters:int,credits:string,byRole:array,jobs:list<array>}
     */
    public static function plan(
        array $scenes,
        array $voices,
        string $model = self::TURBO,
        int $maxCharacters = self::LIMIT
    ): array {
        $rate = match ($model) {
            self::TURBO => 56,
            self::V4 => 112,
            default => throw new InvalidArgumentException('Unsupported dialogue model.'),
        };
        if ($maxCharacters < 1 || $maxCharacters > self::LIMIT) {
            throw new InvalidArgumentException('Choose a character limit between 1 and 10000.');
        }
        if (!array_is_list($scenes)) {
            throw new InvalidArgumentException('Scenes must be an ordered list.');
        }

        $jobs = $roleCounts = $dialogue = $indices = [];
        $current = $total = 0;
        foreach ($scenes as $sceneIndex => $scene) {
            if (!is_array($scene) || !$scene || !array_is_list($scene)) {
                throw new InvalidArgumentException("Scene $sceneIndex must be a nonempty list.");
            }
            $sceneSize = 0;
            $turns = [];
            foreach ($scene as $turnIndex => $turn) {
                $position = "Scene $sceneIndex, turn $turnIndex";
                if (!is_array($turn)) {
                    throw new InvalidArgumentException("$position needs a role and text.");
                }
                $role = self::checked($turn['role'] ?? null, "$position has no valid role.");
                $voice = self::checked($voices[$role] ?? null, "$position has no mapped voice.");
                $text = self::checked($turn['text'] ?? null, "$position has no valid text.");
                $count = mb_strlen($text, 'UTF-8');
                $sceneSize += $count;
                if ($sceneSize > $maxCharacters) {
                    throw new LengthException("Scene $sceneIndex exceeds $maxCharacters characters. Split it explicitly.");
                }
                $roleCounts[$role] = ($roleCounts[$role] ?? 0) + $count;
                $turns[] = ['text' => $text, 'voice' => $voice];
            }

            if ($current + $sceneSize > $maxCharacters) {
                $jobs[] = self::job($indices, $current, $rate, $model, $dialogue);
                $dialogue = $indices = [];
                $current = 0;
            }
            $indices[] = $sceneIndex;
            foreach ($turns as $turn) {
                $dialogue[] = $turn;
            }
            $current += $sceneSize;
            $total += $sceneSize;
        }
        if ($indices) {
            $jobs[] = self::job($indices, $current, $rate, $model, $dialogue);
        }

        $byRole = [];
        foreach ($roleCounts as $role => $n) {
            $byRole[$role] = ['characters' => $n, 'credits' => self::credits($n, $rate)];
        }
        return [
            'characters' => $total,
            'credits' => self::credits($total, $rate),
            'byRole' => $byRole,
            'jobs' => $jobs,
        ];
    }

    private static function checked(mixed $value, string $message): string
    {
        if (!is_string($value) || trim($value) === '' || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException($message);
        }
        return $value;
    }

    private static function job(array $indices, int $count, int $rate, string $model, array $turns): array
    {
        return [
            'scenes' => $indices,
            'characters' => $count,
            'credits' => self::credits($count, $rate),
            'request' => ['model' => $model, 'input' => ['dialogue' => $turns]],
        ];
    }

    private static function credits(int $count, int $rate): string
    {
        $units = $count * $rate;
        return intdiv($units, 10000) . '.' . str_pad((string) ($units % 10000), 4, '0', STR_PAD_LEFT);
    }
}
