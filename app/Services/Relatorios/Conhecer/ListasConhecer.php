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

        foreach (ComposicaoConhecer::BASE_LOCAL[$tipoPessoa] as $chave) {
            $fonte = $this->registro->get($chave);
            // Nome sem palavra pesquisável nunca casa: consultar daria um "nada consta" falso.
            $semNome = NomeTokens::de($alvo['nome']) === [];
            $params = $semNome ? [] : $fonte->params($alvo);
            if ($params === []) {
                // A PEP exige também o CPF inteiro; nas outras só o nome pode faltar.
                $semCpf = $chave === 'pep_cgu' && strlen((string) preg_replace('/\D/', '', $documento)) !== 11;
                $dados['_fontes_excluidas'][$chave] = ['motivo' => 'dado_ausente', 'detalhe' => $fonte->motivoIndisponivel($alvo),
                    'campos' => array_keys(array_filter(['cpf' => $semCpf, 'nome' => $semNome]))];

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
                // A hora e quem buscou vão para o registro que faz as vezes de comprovante.
                $dados['_fontes_meta'][$chave] = ['em' => now()->toIso8601String(), 'status' => 'sucesso', 'provedor' => ListasPublicasProvider::NOME];
            }
        }

        return $dados;
    }

    /**
     * Sócios e administradores nas listas. PEP casa pela máscara do CPF E pelo nome; as outras só pelo
     * nome (`lista` diz qual foi), o que nunca confirma a pessoa.
     *
     * Cada lista responde por si. O que não foi procurado nunca conta como limpo: `sem_resposta` traz a
     * lista não carregada ou com falha (o que ela achou antes de falhar fica em `achados`), e
     * `nao_procurados` o sócio sem nome pesquisável (`sem_nome`) ou sem CPF para a PEP (`sem_cpf`).
     * Sócio empresa (`tipo = PJ`) não se aplica à PEP e não entra nela.
     *
     * @param  list<array{nome: string, mascara?: ?string, tipo?: ?string}>  $pessoas
     * @return array{achados: list<array{nome: string, lista: string, score: int, dados: array<string,mixed>, versao: ?string}>, sem_resposta: list<string>, nao_procurados: list<array{nome: string, lista: string, motivo: string}>}
     */
    public function dosSocios(array $pessoas): array
    {
        $listas = ['pep', 'ofac', 'onu', 'ue', 'uk'];
        $fora = [];
        foreach ($listas as $lista) {
            try {
                if (! $this->busca->disponivel($lista)) {
                    throw new \RuntimeException("A lista {$lista} não foi carregada na base local.");
                }
            } catch (\Throwable $e) {
                report($e);
                $fora[$lista] = true;
            }
        }
        $versoes = $this->versoes();
        $achados = $naoProcurados = [];

        foreach ($pessoas as $pessoa) {
            $nome = trim((string) ($pessoa['nome'] ?? ''));
            $cpf = (string) ($pessoa['mascara'] ?? '');
            foreach ($listas as $lista) {
                if ($lista === 'pep' && ($pessoa['tipo'] ?? null) === 'PJ') {
                    continue;
                }
                $motivo = match (true) {
                    NomeTokens::de($nome) === [] => 'sem_nome',
                    $lista === 'pep' && $this->busca->meioDoCpf($cpf) === null => 'sem_cpf',
                    default => null,
                };
                if ($motivo !== null) {
                    $naoProcurados[] = ['nome' => $nome, 'lista' => $lista, 'motivo' => $motivo];

                    continue;
                }
                if (isset($fora[$lista])) {
                    continue;
                }
                try {
                    $casos = $lista === 'pep' ? $this->busca->porCpfMascarado($lista, $cpf, $nome) : $this->busca->porNome($lista, $nome);
                } catch (\Throwable $e) {
                    report($e);
                    $fora[$lista] = true;

                    continue;
                }
                foreach ($casos as $caso) {
                    $achados[] = ['nome' => $nome, 'lista' => $lista, 'score' => $caso['score'],
                        'dados' => $caso['dados'] + array_intersect_key($caso, ['nome_casado' => true]), 'versao' => $versoes[$lista]];
                }
            }
        }

        return ['achados' => $achados, 'sem_resposta' => array_values(array_intersect($listas, array_keys($fora))),
            'nao_procurados' => $naoProcurados];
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
