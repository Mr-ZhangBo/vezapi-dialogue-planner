<?php

declare(strict_types=1);

use VezApi\Dialogue\DialoguePlanner as Planner;

require dirname(__DIR__) . '/vendor/autoload.php';

$checks = 0;
function same(mixed $actual, mixed $expected): void
{
    global $checks;
    ++$checks;
    if ($actual !== $expected) {
        throw new RuntimeException("Check $checks failed. " . var_export([$actual, $expected], true));
    }
}
function fails(string $class, Closure $run): void
{
    try {
        $run();
    } catch (Throwable $e) {
        same($e::class, $class);
        return;
    }
    throw new RuntimeException('Expected ' . $class);
}
function turn(string $role, string $text): array
{
    return compact('role', 'text');
}

$voices = ['teacher' => 'TEACHER_VOICE_ID', 'student' => 'STUDENT_VOICE_ID'];
$scenes = [
    [turn('teacher', 'Say hello.'), turn('student', 'Hello!')],
    [turn('teacher', 'Say goodbye.'), turn('student', 'Bye!')],
];
$small = Planner::plan($scenes, $voices, maxCharacters: 25);
same($small['characters'], 32);
same($small['credits'], '0.1792');
same($small['byRole']['teacher'], ['characters' => 22, 'credits' => '0.1232']);
same($small['byRole']['student'], ['characters' => 10, 'credits' => '0.0560']);
same(array_column($small['jobs'], 'scenes'), [[0], [1]]);
same(array_column($small['jobs'], 'credits'), ['0.0896', '0.0896']);
same($small['jobs'][0]['request'], ['model' => Planner::TURBO, 'input' => ['dialogue' => [
    ['text' => 'Say hello.', 'voice' => 'TEACHER_VOICE_ID'],
    ['text' => 'Hello!', 'voice' => 'STUDENT_VOICE_ID'],
]]]);
$full = Planner::plan($scenes, $voices);
same($full['credits'], $small['credits']);
same($full['jobs'][0]['scenes'], [0, 1]);
same(array_column($full['jobs'][0]['request']['input']['dialogue'], 'text'), ['Say hello.', 'Hello!', 'Say goodbye.', 'Bye!']);
same(Planner::plan($scenes, $voices, Planner::V4)['credits'], '0.3584');
same(Planner::plan([], []), ['characters'=>0, 'credits'=>'0.0000', 'byRole'=>[], 'jobs'=>[]]);

$boundary = [[turn('teacher', str_repeat('𠮷', 9999)), turn('student', '!')], [turn('teacher', 'A')]];
$result = Planner::plan($boundary, $voices);
same(array_column($result['jobs'], 'characters'), [10000, 1]);
same($result['credits'], '56.0056');
$unicode = [[turn('teacher', " e\u{0301} 🎧 "), turn('student', '[sighs] 好')]];
same(Planner::plan($unicode, $voices)['characters'], 15);
$dialogue = [[turn('teacher', str_repeat('a', 4200))], [turn('student', str_repeat('b', 4800))],
    [turn('teacher', str_repeat('c', 1100))]];
$plan = Planner::plan($dialogue, $voices);
same(array_column($plan['jobs'], 'characters'), [9000, 1100]);
same($plan['credits'], '56.5600');
same(Planner::plan($dialogue, $voices, Planner::V4)['credits'], '113.1200');
fails(LengthException::class, fn() => Planner::plan($scenes, $voices, maxCharacters: 15));
fails(LengthException::class, fn() => Planner::plan([[turn('teacher', str_repeat('a', 10001))]], $voices));
foreach ([0, -1, 10001] as $badLimit) {
    fails(InvalidArgumentException::class, fn() => Planner::plan($scenes, $voices, maxCharacters: $badLimit));
}
foreach ([['bad'], [null], [[]], [[false]], [4=>[turn('teacher','x')]], [[turn('missing','oops')]],
          [[turn('teacher', "\xff")]], [[turn('teacher', ' ')]], [[['role'=>'teacher']]]] as $bad) {
    fails(InvalidArgumentException::class, fn()=>Planner::plan($bad,$voices));
}
fails(InvalidArgumentException::class, fn()=>Planner::plan($scenes, ['teacher'=>' ', 'student'=>'X']));
fails(InvalidArgumentException::class, fn()=>Planner::plan($scenes, $voices, 'unknown'));
echo "$checks checks passed. No network.\n";
