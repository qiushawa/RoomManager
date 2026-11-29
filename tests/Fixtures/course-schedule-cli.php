<?php

$payload = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);

if (($argv[1] ?? null) !== '--input-json'
    || $payload['year'] !== 115
    || $payload['seme'] !== 1
    || $payload['building'] !== 'GC'
    || ! str_starts_with($payload['classrooms'][0], 'BGC101,')
) {
    fwrite(STDERR, 'Unexpected course schedule query parameters.');
    exit(1);
}

$record = ['n' => '匯入課程', 'i' => '教師', 'd' => 3, 'p' => [1]];
echo json_encode([['cid' => 'BGC101', 'r' => [$record, $record]]], JSON_THROW_ON_ERROR);
