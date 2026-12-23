<?php

namespace App\Services\Investigacao;

use App\Services\Consultas\Fontes\CadastroFonte;
use App\Services\Consultas\Providers\MinhaReceitaProvider;
use App\Support\Cnpj;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

final class ComplementarCnpjEstudio
{
    public function __construct(private MinhaReceitaProvider $provider, private CadastroFonte $cadastro) {}

    /** Executado após a transação, só para a ficha nova do cadastro individual. */
    public function executar(int $conta, int $id, string $cnpj): array
    {
        $falha = ['socios' => [], 'aviso' => 'Não foi possível obter a razão social e os sócios. A ficha foi criada sem nome.'];
        try {
            $resposta = $this->provider->consultar('', ['cnpj' => $cnpj, 'reserva' => false]);
        } catch (ConnectionException) {
            return $falha;
        }

        $raw = $resposta->raw;
        $nome = is_string($raw['razao_social'] ?? null) ? trim($raw['razao_social']) : '';
        if ($resposta->status !== 'sucesso' || $nome === ''
            || (isset($raw['cnpj']) && (! is_string($raw['cnpj']) || Cnpj::normalizar($raw['cnpj']) !== $cnpj))) {
            return $falha;
        }

        // Não sobrescrever um nome que chegou pelo acervo durante a requisição.
        DB::table('pessoas')->where(['user_id' => $conta, 'id' => $id, 'documento' => $cnpj])
            ->whereNull('nome')->update(['nome' => $nome]);

        $qsa = is_array($raw['qsa'] ?? null) ? array_filter($raw['qsa'], 'is_array') : [];
        $dados = $this->cadastro->normalizar(['qsa' => array_values($qsa)]);

        return ['socios' => array_map(fn ($socio) => [
            'nome' => $socio['nome'],
            'documento_ou_mascara' => $socio['cpf_cnpj'],
            'tipo' => $socio['tipo'],
            'qualificacao' => $socio['qualificacao'],
        ], $dados['qsa'])];
    }
}
