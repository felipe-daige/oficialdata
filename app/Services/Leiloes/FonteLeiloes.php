<?php

namespace App\Services\Leiloes;

interface FonteLeiloes
{
    public function chave(): string;

    public function nome(): string;

    /** @return list<string> URLs canônicas dos anúncios da capital. */
    public function listar(NavegadorLeiloes $nav): array;

    /** @return array<string, mixed>|null Nulo para lotes fora da coleta. */
    public function ler(string $html, string $url): ?array;
}
