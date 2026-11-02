<?php

use App\Services\Api\IntencaoCndEstadual;

it('reserva estadual sobrevive a nova instância e não libera arquivo vazio ou outro alvo', function () {
    $dir = sys_get_temp_dir().'/cnd-api-'.Str::uuid();
    $id = (string) Str::uuid();
    try {
        $store = new IntencaoCndEstadual($dir);
        expect($store->reservar($id, '63112970000107', 'sefaz_rs_csf'))->toBeTrue();
        $path = $dir.'/'.$id.'.json';
        $original = file_get_contents($path);
        expect((new IntencaoCndEstadual($dir))->reservar($id, '63112970000107', 'sefaz_rs_csf'))->toBeFalse()
            ->and($store->reservar($id, '44230464000160', 'sefaz_rs_csf'))->toBeFalse()
            ->and(file_get_contents($path))->toBe($original)
            ->and(fileperms($path) & 0777)->toBe(0600);
        file_put_contents($path, '');
        expect($store->reservar($id, '63112970000107', 'sefaz_rs_csf'))->toBeFalse();
    } finally {
        @unlink($dir.'/'.$id.'.json');
        @rmdir($dir);
    }
});

it('identificador caminho ou alvo inválido não cria reserva', function () {
    $dir = sys_get_temp_dir().'/cnd-api-'.Str::uuid();
    $store = new IntencaoCndEstadual($dir);
    expect(fn () => $store->reservar('../fora', '63112970000107', 'sefaz_rs_csf'))->toThrow(InvalidArgumentException::class)
        ->and(is_dir($dir))->toBeFalse();
});
