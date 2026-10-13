<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;

class ComposicaoBens
{
    private array $cortadas = [];

    public function __construct(private CatalogoFontesAvulsas $catalogo, private PesquisaPreviaBensFonte $pesquisa) {}

    public function precosPorUf(User $owner): array
    {
        if (! in_array('pesquisa_previa_bens', $this->catalogo->chavesDisponiveis(userId: $owner->id), true)) {
            return [];
        }

        return $this->pesquisa->precosPorUf(['user_id' => $owner->id]);
    }

    public function patrimonio(string $tipo, array $ufs): array
    {
        $chaves = (array) config('relatorios.bens.fontes');
        if ($tipo !== 'PF') {
            $chaves = array_values(array_diff($chaves, ['bcb_valores_receber']));
        }
        $base = $this->filtrar($chaves, $tipo);
        if ($tipo === 'PF') {
            $base = array_values(array_diff($base, ['participacao_societaria']));
        }
        $mapa = ['base' => $base];
        foreach ($ufs as $uf) {
            if ((float) config("rpa.onr.cobertura_por_uf.{$uf}.valor", 0) > 0) {
                $mapa[$uf] = $this->filtrar(['pesquisa_previa_bens'], $tipo);
            }
        }

        return $mapa;
    }

    public function empresas(): array
    {
        return $this->filtrar((array) config('relatorios.bens.fontes_empresas'), 'PJ');
    }

    public function detalhesSigef(): array
    {
        return $this->filtrar(['sigef_detalhes_parcela'], 'PJ');
    }

    public function indisponiveis(): array
    {
        return array_keys($this->cortadas);
    }

    private function filtrar(array $chaves, string $tipo): array
    {
        $disponiveis = $this->catalogo->chavesDisponiveis();
        $saida = [];
        foreach ($chaves as $chave) {
            if (in_array($chave, $disponiveis, true) && $this->catalogo->aceitaTipo($chave, $tipo)) {
                $saida[] = $chave;
            } elseif ($chave !== 'bcb_valores_receber' || $tipo === 'PF') {
                $this->cortadas[$chave] = true;
            }
        }

        return $saida;
    }
}
