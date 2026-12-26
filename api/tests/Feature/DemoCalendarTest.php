<?php

use Database\Seeders\DemoCalendarSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('PUB-04 los datos de ejemplo del calendario se agregan una sola vez y no cambian los que ya existían', function () {
    Storage::fake((string) config('filesystems.default'));
    $db = DB::connection('platform');
    $items = fn () => $db->select('SELECT id, title, status, lock_version FROM content_items ORDER BY id');
    $before = $items();
    (new DemoCalendarSeeder)->run();
    $once = $items();
    (new DemoCalendarSeeder)->run();
    expect($items())->toEqual($once);
    $ids = array_column($before, 'id');
    expect(array_values(array_filter($once, fn ($r) => in_array($r->id, $ids, true))))->toEqual($before);
    foreach (['Barista invitado', 'Frase motivadora del lunes', 'Vista desde el piso 12'] as $title) {
        expect(array_filter($once, fn ($r) => $r->title === $title))->toHaveCount(1);
    }
});
