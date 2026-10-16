<?php

use App\Support\DataBr;

it('lê data BR com hora como dia/mês, nunca no formato americano', function () {
    expect(DataBr::parse('01/10/2026 12:00:00')?->toDateTimeString())->toBe('2026-10-01 12:00:00')
        ->and(DataBr::parse('14/10/2026 11:51:42')?->toDateTimeString())->toBe('2026-10-14 11:51:42')
        ->and(DataBr::parse('14/10/2026 11:51')?->toDateTimeString())->toBe('2026-10-14 11:51:00')
        ->and(DataBr::parse('14/10/2026')?->toDateTimeString())->toBe('2026-10-14 00:00:00')
        ->and(DataBr::parse('2026-10-14T11:51:42')?->toDateTimeString())->toBe('2026-10-14 11:51:42')
        ->and(DataBr::parse('31/02/2026 10:00:00'))->toBeNull();
});
