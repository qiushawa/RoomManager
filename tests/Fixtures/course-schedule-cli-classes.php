<?php

/**
 * 模擬 scheduleCLI.py 的輸出（含開課班級 `c`）：
 * 「資料結構」由同一位老師教兩個班，甲班週一、週三上課（跨日），乙班週二上課。
 */
$payload = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);

if (($argv[1] ?? null) !== '--input-json' || ! is_array($payload['classrooms'] ?? null)) {
    fwrite(STDERR, 'Unexpected course schedule query parameters.');
    exit(1);
}

echo json_encode([[
    'cid' => 'BGC101',
    'r' => [
        ['n' => '資料結構', 'c' => '資工二甲', 'i' => '王老師', 'd' => 1, 'p' => [1, 2]],
        ['n' => '資料結構', 'c' => '資工二甲', 'i' => '王老師', 'd' => 3, 'p' => [3]],
        ['n' => '資料結構', 'c' => '資工二乙', 'i' => '王老師', 'd' => 2, 'p' => [1]],
    ],
]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
