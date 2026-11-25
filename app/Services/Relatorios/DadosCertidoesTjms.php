<?php

namespace App\Services\Relatorios;

use Illuminate\Support\Facades\Validator;

/** Dados declarados pelo solicitante; nunca inferidos de nome, CPF ou gênero aparente. */
class DadosCertidoesTjms
{
    public function campos(string $tipo, string $pessoa, array $ufs): array
    {
        if ($pessoa !== 'PF' || ! in_array('MS', $ufs, true) || ! in_array($tipo, ['essencial', 'completo', 'inquilino'], true)) {
            return [];
        }

        $mapa = $tipo === 'inquilino'
            ? app(ComposicaoInquilino::class)->principal('PF', ['MS'])
            : app(ComposicaoEssencial::class)->principal('PF', 'MS', ['MS'], $tipo);
        $fontes = $mapa['MS'] ?? [];
        $criminal = in_array('certidao_tjms_criminal', $fontes, true);
        if (! $criminal && ! array_intersect(['certidao_tjms', 'certidao_tjms_direta'], $fontes)) {
            return [];
        }

        // A cível sai do portal eproc no modo "somente com CPF" (23/11/2026): basta o nome. Identidade,
        // gênero e filiação são exigências do SAJ, onde a criminal continua.
        return $criminal
            ? ['nome', 'rg', 'rg_digito', 'cin_expedicao', 'genero', 'nome_mae', 'nome_pai', 'nascimento_iso']
            : ['nome'];
    }

    public function validar(array $dados, array $campos): array
    {
        if ($campos === []) {
            return [];
        }
        $regras = [
            'nome' => 'required|string|max:200',
            'rg' => 'required_without:cin_expedicao|nullable|regex:/^[0-9]{1,20}$/',
            'rg_digito' => 'nullable|regex:/^[0-9]{1,2}$/',
            'cin_expedicao' => 'required_without:rg|nullable|date_format:Y-m-d|before_or_equal:today',
            'genero' => 'required|in:M,F',
            'nome_mae' => 'required|string|max:200',
            'nome_pai' => 'required|string|max:200',
            'nascimento_iso' => 'required|date_format:Y-m-d|before:today|after:1900-01-01',
        ];

        return Validator::make($dados, array_intersect_key($regras, array_flip($campos)))->validate();
    }
}
