# Plan ElevenLabs dialogue costs in PHP

A listening exercise contains a question and its answer. If a batch fills up after the question, the answer can end up in a different audio file. This library keeps each exchange together, maps local character names to voices and estimates the credits VezAPI would reserve before you run a job.

The planner runs offline. It makes no HTTP requests and requires no API key. It supports the dialogue input of ElevenLabs V4 and V4 Turbo on VezAPI.

## Run a two-scene example

Use PHP 8.2 or later in the PHP 8 series with mbstring. Install with Composer.

```sh
composer require vezapi/dialogue-planner
```

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use VezApi\Dialogue\DialoguePlanner;

$voices = ['teacher' => 'TEACHER_VOICE_ID', 'student' => 'STUDENT_VOICE_ID'];
$scenes = [
    [
        ['role' => 'teacher', 'text' => 'Say hello.'],
        ['role' => 'student', 'text' => 'Hello!'],
    ],
    [
        ['role' => 'teacher', 'text' => 'Say goodbye.'],
        ['role' => 'student', 'text' => 'Bye!'],
    ],
];

$plan = DialoguePlanner::plan($scenes, $voices, maxCharacters: 25);
foreach ($plan['jobs'] as $job) {
    echo implode(',', $job['scenes']), ' => ', $job['credits'], PHP_EOL;
}
echo $plan['credits'], PHP_EOL;
```

The output is `0 => 0.0896`, `1 => 0.0896`, then `0.1792`. Each exercise contains 16 characters. A deliberately small 25-character limit produces two jobs. Remove that argument and both scenes fit into one job with the same estimated total. Only the text is counted. The 22 teacher characters account for 0.1232 credits and the 10 student characters for 0.0560.

## Budget a longer recording

For three scenes of 4,200, 4,800 and 1,100 characters, the default 10,000-character limit puts the first two scenes together. The last scene starts a new job. To compare models, pass `DialoguePlanner::V4` instead of the default `DialoguePlanner::TURBO` as the third argument.

| Request | Characters | V4 Turbo credits | V4 credits |
| --- | ---: | ---: | ---: |
| Scenes 0 and 1 | 9,000 | 50.4000 | 100.8000 |
| Scene 2 | 1,100 | 6.1600 | 12.3200 |
| Total | 10,100 | 56.5600 | 113.1200 |

VezAPI checked these rates on December 18, 2026. V4 Turbo reserves 5.6 credits per 1,000 characters and V4 reserves 11.2, both proportionally. Check [the ElevenLabs API pricing table on VezAPI](https://vezapi.com/models/elevenlabs/#pricing) before relying on these fixed rates. The totals sum initial holds. Final charges depend on actual reported consumption. Use the per-role split only for planning. Settlement applies to the whole task.

## Integrate safely

- The input is an ordered list of scenes. Each scene is a nonempty list of turns with a role and UTF-8 text. Audio tags, spaces, combining marks and punctuation count. The planner adds no separators. An empty scene list yields no jobs.
- `byRole` reports characters and credits for each role. Each job includes zero-based scene indices and a separate `request`. Only the request belongs in the API body. Credit values are decimal strings with four fractional digits.
- A missing voice mapping or malformed turn raises `InvalidArgumentException`. A scene exceeding the limit raises `LengthException` with its index. Choose a natural break yourself. Placeholder voice IDs illustrate the shape only. The planner cannot confirm which voices are available to your account.
- On your server, supply supported voice IDs. Send each job's `request` to `POST /api/v1/jobs/createTask` with server-side authentication. Check HTTP and API status. Save `data.taskId` with the scene indices. Use `GET /api/v1/jobs/recordInfo?taskId=YOUR_TASK_ID` to check an existing job after a timeout. Once it succeeds, decode `data.resultJson` and read `resultUrls`. Creating a second job for the same audio could reserve credits again.

For a source checkout, run `composer install` then `composer test`. The fixtures use synthetic scripts. No speech was generated.
