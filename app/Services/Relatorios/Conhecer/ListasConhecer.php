<?php

namespace App\Services\Relatorios\Conhecer;

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Providers\ListasPublicasProvider;
use App\Services\ListasPublicas\BuscaListasPublicas;
use App\Services\ListasPublicas\NomeTokens;
use App\Services\ListasPublicas\SincronizacaoListasPublicas;

/**
 * PEP, União Europeia e Reino Unido lidos direto da base própria, sem passar por `pronta()`: as três
 * fontes seguem fechadas no catálogo. Lista que não respondeu nunca sai como limpa.
 */
class ListasConhecer
{
    public function __construct(
        private BuscaListasPublicas $busca,
        private ListasPublicasProvider $provedor,
        private FonteRegistry $registro,
    ) {}

    /**
     * Blocos do alvo no formato de `resultado_dados`, para o `LeitorResultados` ler: o bloco da fonte,
     * ou `_fontes_erro` (a lista não respondeu) ou `_fontes_excluidas` (sem nome para pesquisar).
     *
     * @return array<string, array<string, mixed>>
     */
    public function doAlvo(string $tipoPessoa, string $documento, string $nome): array
    {
        $alvo = ['tipo_pessoa' => $tipoPessoa, 'documento' => $documento, 'nome' => trim($nome)];
        $dados = [];

        foreach ($tipoPessoa === 'PF' ? ['pep_cgu', 'ue_sancoes', 'uk_sancoes'] : ['ue_sancoes', 'uk_sancoes'] as $chave) {
            $fonte = $this->registro->get($chave);
            // Nome sem palavra pesquisável nunca casa: consultar daria um "nada consta" falso.
            $params = NomeTokens::de($alvo['nome']) === [] ? [] : $fonte->params($alvo);
            if ($params === []) {
                $dados['_fontes_excluidas'][$chave] = ['motivo' => 'dado_ausente', 'detalhe' => $fonte->motivoIndisponivel($alvo), 'campos' => ['nome']];

                continue;
            }

            $status = 'retry';
            $bloco = [];
            try {
                $resposta = $this->provedor->consultar($fonte->slug(), $params);
                $status = $resposta->status;
                $bloco = $fonte->normalizar($resposta->raw, $status);
            } catch (\Throwable $e) {
                report($e);
            }

            if ($bloco === []) {
                $dados['_fontes_erro'][$chave] = ['origem' => 'integracao', 'status' => $status, 'codigo' => null, 'tentativas' => 1];
            } else {
                $dados[$chave] = $bloco[$chave];
            }
        }

        return $dados;
    }

    /**
     * Sócios e administradores nas listas. PEP casa pela máscara do CPF E pelo nome; as outras só pelo
     * nome (`lista` diz qual foi), o que nunca confirma a pessoa. Sem máscara não há busca na PEP, e
     * nome sem palavra pesquisável não é procurado: quem chama decide como mostrar os dois.
     *
     * @param  list<array{nome: string, mascara?: ?string}>  $pessoas
     * @return list<array{nome: string, lista: string, score: int, dados: array<string,mixed>, versao: ?string}>
     *
     * @throws \RuntimeException lista não carregada: devolver vazio passaria por "nenhum achado"
     */
    public function dosSocios(array $pessoas): array
    {
        $listas = ['pep', 'ofac', 'onu', 'ue', 'uk'];
        foreach ($listas as $lista) {
            if (! $this->busca->disponivel($lista)) {
                throw new \RuntimeException("A lista {$lista} não foi carregada na base local.");
            }
        }
        $versoes = $this->versoes();
        $achados = [];

        foreach ($pessoas as $pessoa) {
            $nome = trim((string) ($pessoa['nome'] ?? ''));
            if (NomeTokens::de($nome) === []) {
                continue;
            }
            foreach ($listas as $lista) {
                $casos = $lista === 'pep'
                    ? $this->busca->porCpfMascarado($lista, (string) ($pessoa['mascara'] ?? ''), $nome)
                    : $this->busca->porNome($lista, $nome);
                foreach ($casos as $caso) {
                    $achados[] = ['nome' => $nome, 'lista' => $lista, 'score' => $caso['score'],
                        'dados' => $caso['dados'] + array_intersect_key($caso, ['nome_casado' => true]), 'versao' => $versoes[$lista]];
                }
            }
        }

        return $achados;
    }

    /** @return array<string, ?string> versão da última carga boa de cada lista; `null` se não há ou falhou */
    public function versoes(): array
    {
        $versoes = [];
        foreach (array_keys(SincronizacaoListasPublicas::IMPORTADORES) as $lista) {
            try {
                $versoes[$lista] = $this->busca->versao($lista);
            } catch (\Throwable $e) {
                report($e);
                $versoes[$lista] = null;
            }
        }

        return $versoes;
    }
}
