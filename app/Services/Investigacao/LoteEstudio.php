<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Api\BuscaNacional\PainelBuscaNacional;
use App\Services\Api\BuscaNacional\ProjecaoBuscaNacional;
use App\Services\Api\BuscaNacional\ResultadoBuscaNacional;
use App\Services\Investigacao\Cruzamento\EnderecoMaisProvavel;
use App\Services\Investigacao\Cruzamento\ExtratorAtomos;
use App\Support\AccountContext;
use App\Support\Api\ChavesDaFonte;
use App\Support\Dinheiro;
use App\Support\Mapas\EnderecoTexto;
use App\Support\Pdf\Ficha;
use App\Support\TelefoneBr;
use App\Support\TextoOficial;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/** Recorte do lote autorizado. Não consulta o histórico da pessoa nem devolve blocos brutos. */
final class LoteEstudio
{
    public function __construct(
        private readonly ExtratorAtomos $extrator,
        private readonly ProjecaoBuscaNacional $projecao,
        private readonly PainelBuscaNacional $painel,
        private readonly ResultadoPorPessoa $pessoas,
        private readonly ResultadoBuscaNacional $resultado,
        private readonly FamiliasLoteEstudio $familias,
        private readonly MatriculaLoteEstudio $matricula,
        private readonly RuralLoteEstudio $rural,
        private readonly FichaPessoa $ficha,
    ) {}

    /**
     * `$resultados` recorta o lote numa pessoa: as linhas de um único grupo de
     * `ResultadoPorPessoa::agrupar()`. Quem chama garante o grupo único, por isso o recorte não
     * vazio é sempre lido como individual, com uma resposta por fonte. Sem ele, ou com a coleção
     * vazia, o lote inteiro.
     *
     * @param  Collection<int, ConsultaResultado>|null  $resultados
     */
    public function ler(ConsultaLote $lote, ?Collection $resultados = null): array
    {
        $dados = $contatos = $tribunais = [];
        $data = null;
        $nacional = PainelBuscaNacional::ehBuscaNacional($lote);
        $recorte = $resultados !== null && $resultados->isNotEmpty();
        $linhas = $recorte ? $resultados : $lote->resultados()->get([
            'id', 'consulta_lote_id', 'status', 'resultado_dados', 'consultado_em',
            'alvo_documento', 'participante_id', 'cliente_id',
        ]);
        $resultados = $recorte ? $this->respostasEfetivas($lote, $linhas) : $linhas;
        foreach ($resultados as $linha) {
            $blocos = (array) $linha->resultado_dados;
            // `_fontes_meta`, `_fontes_erro` e afins são mapas por fonte: unem, não se substituem.
            foreach ($blocos as $chave => $bloco) {
                if ($recorte && str_starts_with($chave, '_') && is_array($bloco)) {
                    $dados[$chave] = ($dados[$chave] ?? []) + $bloco;
                }
            }
            $dados += $blocos;
            $data ??= $linha->consultado_em;
            if (! $nacional) {
                array_push($contatos, ...$this->contatos($blocos));
                if (! $recorte) {
                    $fontes = $lote->fontes_selecionadas ?? array_keys($blocos);
                    array_push($tribunais, ...$this->projecao->avulsas($fontes, $blocos));
                }
            }
        }
        // No recorte, os tribunais saem do conjunto unido: por linha, a fonte ausente numa delas falharia.
        if ($recorte && ! $nacional) {
            $tribunais = $this->projecao->avulsas($lote->fontes_selecionadas ?? array_keys($dados), $dados);
        }
        if ($nacional) {
            $projetados = $this->projecao->projetar($lote, $dados, $data)['tribunais'];
            $tribunais = array_filter($projetados, fn ($t) => $t['estado'] !== 'nao_executado');
        }
        $andamento = $this->painel->andamento($lote, $dados, $tribunais);
        $resultado = $this->resultado->consolidar($tribunais, $dados);
        $porFonte = array_column($andamento, null, 'fonte');
        $partes = $resultados->count() === 1 && ($recorte || $lote->total_participantes === 1)
            ? $this->partesConsultadas($tribunais, $dados) : [];
        $processos = [];
        foreach ($resultado['processos'] as $processo) {
            $origens = array_map(fn ($fonte) => $porFonte[$fonte], $processo['fontes']);
            // O CNJ pode vir de dois graus ou até de outro tribunal. Nunca atribuir um grau por inferência.
            $graus = array_unique(array_column(array_filter($origens, fn ($o) => $o['sigla'] === $processo['sigla']), 'grau'));
            $processos[] = Arr::only($processo, ['numero', 'ano', 'classe', 'assunto', 'orgao', 'distribuicao']) + [
                'tribunal' => $processo['sigla'], 'grau' => count($graus) === 1 ? reset($graus) : null,
                'fonte' => $processo['fontes'][0] ?? ($processo['bndt'] ? 'bndt' : null),
            ] + ($partes[preg_replace('/\D/', '', $processo['numero'] ?? '')] ?? []);
        }

        $tipos = array_count_values(array_column($contatos, 'tipo'));
        $falhas = $inconclusivos = $pesquisas = [];
        $limitadas = array_column($tribunais, 'relacao_limitada', 'fonte');
        $feitas = 0;
        foreach ($andamento as $pesquisa) {
            $fonte = $pesquisa['fonte'];
            $pesquisas[] = Arr::only($pesquisa, ['fonte', 'sigla', 'grau', 'estado', 'n']) + [
                'logo' => $this->pessoas->logo($fonte),
                'limitada' => $pesquisa['tem_mais_paginas'] || ($limitadas[$fonte] ?? false),
            ];
            if (! in_array($pesquisa['estado'], ['fila', 'pesquisando'], true)) {
                $feitas++;
            }
            if ($pesquisa['estado'] === 'falhou') {
                $falhas[] = Arr::only($pesquisa, ['fonte', 'sigla', 'grau']);
            } elseif ($pesquisa['estado'] === 'inconclusivo') {
                $inconclusivos[] = Arr::only($pesquisa, ['fonte', 'sigla', 'grau']);
            }
        }
        $resumo = [
            'consultado_em' => ($data ?? $lote->created_at)?->toIso8601String(),
            'enderecos' => $tipos['endereco'] ?? 0, 'telefones' => $tipos['telefone'] ?? 0, 'emails' => $tipos['email'] ?? 0,
            'processos' => $resultado['total'], 'previstas' => count($andamento), 'feitas' => $feitas,
            'tribunais_com_processo' => count($resultado['tribunais']),
            'tribunais' => array_map(fn ($t) => Arr::only($t, ['sigla', 'n']), $resultado['tribunais']),
            'pesquisas' => $pesquisas, 'falhas' => $falhas, 'inconclusivos' => $inconclusivos,
        ];

        // Não cruzar quadros societários nem combinar score e renda de pessoas diferentes.
        $individual = $recorte || ($lote->total_participantes <= 1 && $resultados->count() === 1);
        $familias = $this->familias->ler($lote->user_id, $resultados, $individual);
        if ($individual && (isset($dados['registradores_matricula']) || isset($dados['registradores_matricula_direta']))) {
            // No recorte, a pessoa pode ter outras linhas antes da linha da matrícula.
            $linha = $resultados->first(fn ($r) => isset($r->resultado_dados['registradores_matricula'])
                || isset($r->resultado_dados['registradores_matricula_direta']));
            $matricula = $this->matricula->ler($linha, app(AccountContext::class));
            if ($matricula) {
                $familias['matricula'] = $matricula;
            }
        }
        if ($individual && ($rural = $this->rural->ler($dados))) {
            $familias['rural'] = $rural;
        }
        $resumo += $familias['resumo'];

        $motivo = $lote->sensivel_finalidade;

        $mesmoAlvo = $individual || ($lote->total_participantes <= 1
            && $linhas->groupBy(fn ($linha) => match (true) {
                filled($linha->alvo_documento) => 'documento:'.$linha->alvo_documento,
                $linha->participante_id !== null => 'participante:'.$linha->participante_id,
                $linha->cliente_id !== null => 'cliente:'.$linha->cliente_id,
                default => 'resultado:'.$linha->id,
            })->count() === 1);
        $credito = $mesmoAlvo && \App\Support\FonteSensivel::liberada('serasa') ? $this->ficha->creditoReunido($linhas) : [];

        if ($credito && $lote->origem === 'investigacao'
            && ($doc = \App\Support\Documento::normalizar($linhas->first()?->alvo_documento))) {
            $anteriores = $this->ficha->creditoAnterior(
                $lote->user_id, $doc, $lote->id,
                array_values(array_diff(CreditoReunido::FONTES, (array) $lote->fontes_selecionadas)),
            );
            $credito = $this->ficha->creditoReunido((function () use ($linhas, $anteriores) {
                yield from $linhas;
                yield from $anteriores;
            })());
        }

        return compact('contatos', 'processos', 'resumo', 'motivo') + $familias + $credito;
    }

    /**
     * As linhas da pessoa, da mais recente para a mais antiga, cada uma só com as fontes em que a
     * resposta dela é a escolhida por `Ficha::escolherRespostas`, como na lista por pessoa.
     *
     * @param  Collection<int, ConsultaResultado>  $linhas
     * @return Collection<int, ConsultaResultado>
     */
    private function respostasEfetivas(ConsultaLote $lote, Collection $linhas): Collection
    {
        $linhas = $linhas->sortByDesc(fn ($r) => [$r->consultado_em?->getTimestamp() ?? 0, $r->id])->values();
        if ($linhas->count() === 1) {
            return $linhas;
        }
        $historico = [];
        foreach ($linhas as $linha) {
            array_push($historico, ...$this->ficha->respostas($lote->user_id, $linha, ''));
        }
        $escolhidas = Ficha::escolherRespostas($historico);

        return $linhas->map(function (ConsultaResultado $linha) use ($escolhidas) {
            $dados = (array) $linha->resultado_dados;
            foreach ($escolhidas as $fonte => $escolhida) {
                if ($escolhida['resultado_id'] === $linha->id) {
                    continue;
                }
                unset($dados[$fonte], $dados['_fontes_meta'][$fonte], $dados['_fontes_erro'][$fonte], $dados['_fontes_excluidas'][$fonte]);
                // O cadastro do CNPJ fica na raiz do resultado.
                if ($fonte === 'cadastro') {
                    unset($dados['razao_social'], $dados['qsa']);
                }
            }

            return (clone $linha)->setAttribute('resultado_dados', $dados);
        });
    }

    /** O consolidado não expõe as partes. Só ligar o papel explícito do alvo ao mesmo CNJ, sem nomes. */
    private function partesConsultadas(array $tribunais, array $dados): array
    {
        $partes = [];
        foreach ($tribunais as $tribunal) {
            if ($tribunal['estado'] !== 'positiva') {
                continue;
            }
            foreach (ChavesDaFonte::de($tribunal['fonte']) as $chave) {
                foreach ((array) ($dados[$chave]['registros'] ?? []) as $r) {
                    if (! is_array($r)) {
                        continue;
                    }
                    $numero = $r['processo'] ?? $r['numero'] ?? $r['numero_processo'] ?? $r['numero_cnj'] ?? null;
                    $cnj = is_string($numero) ? preg_replace('/\D/', '', $numero) : '';
                    if (strlen($cnj) !== 20) {
                        continue;
                    }
                    foreach (['parte_consultada_polo', 'parte_consultada'] as $campo) {
                        $polo = is_string($r[$campo] ?? null) ? trim(explode(':', $r[$campo], 2)[0]) : '';
                        if ($polo !== '') {
                            $papel = match (mb_strtolower($polo)) {
                                // O papel identifica a posição no processo. A ficha orienta o texto do cartão.
                                'ré', 'réu', 'reu', 'requerido', 'requerida', 'passivo', 'polo passivo' => 'Polo Passivo',
                                'autor', 'autora', 'requerente', 'ativo', 'polo ativo' => 'Polo Ativo',
                                default => null,
                            };
                            if ($papel) {
                                $partes[$cnj]['papeis'][$papel] = true;
                            }
                        }
                    }
                    $valor = $r['normalizado_valor_acao'] ?? $r['valor_acao'] ?? $r['valor_causa'] ?? $r['valor_da_causa'] ?? null;
                    if (is_string($valor) && preg_match('/^(?:R\$\s*)?(?:\d{1,3}(?:\.\d{3})+|\d+),\d{2}$/u', trim($valor))) {
                        $valor = Dinheiro::deBrl($valor);
                    }
                    if (is_numeric($valor) && is_finite((float) $valor) && $valor > 0) {
                        $partes[$cnj]['valores'][Dinheiro::brl((float) $valor)] = true;
                    }
                }
            }
        }

        return array_map(static function (array $parte) {
            $papeis = $parte['papeis'] ?? [];
            $valores = $parte['valores'] ?? [];

            return array_filter([
                'papel' => count($papeis) === 1 ? array_key_first($papeis) : null,
                'valor' => count($valores) === 1 ? array_key_first($valores) : null,
            ]);
        }, $partes);
    }

    private function contatos(array $dados): array
    {
        $contatos = [];
        foreach (['cadastro_quod', 'investigativa_cpf'] as $fonte) {
            $bloco = $dados[$fonte] ?? null;
            if (! is_array($bloco) || ! empty($bloco['nada_consta']) || isset($dados['_fontes_erro'][$fonte])) {
                continue;
            }
            foreach ($this->extrator->extrair($fonte, $bloco) as $atomo) {
                $tipo = $atomo->tipo;
                $valor = $atomo->valor;
                $partes = null;
                if ($tipo === 'endereco') {
                    $partes = $fonte === 'cadastro_quod'
                        ? EnderecoMaisProvavel::campos(mb_strtoupper($valor))
                        : EnderecoTexto::partes($valor) ?? EnderecoMaisProvavel::campos(mb_strtoupper($valor));
                } elseif ($tipo === 'telefone') {
                    $valor = TelefoneBr::formatar($valor);
                } else {
                    continue;
                }
                $contatos[] = compact('tipo', 'valor', 'fonte') + [
                    'cidade' => $partes['cidade'] ?? $partes['municipio'] ?? null, 'uf' => $partes['uf'] ?? null,
                    // O endereço sai em linhas. Sem as partes, a tela mostra o texto da fonte.
                    'rua' => empty($partes['logradouro']) ? null : TextoOficial::nomeProprio(implode(', ', array_filter([$partes['logradouro'], $partes['numero'] ?? null]))),
                    'complemento' => ($partes['complemento'] ?? null) ?: null, 'bairro' => TextoOficial::nomeProprio($partes['bairro'] ?? null),
                    'cep' => empty($partes['cep']) ? null : preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', $partes['cep']),
                    'visto_em' => $atomo->dados['visto_em'] ?? null,
                ];
            }
            if ($fonte === 'investigativa_cpf') {
                foreach ((array) ($bloco['emails'] ?? []) as $email) {
                    if (is_string($email) && trim($email) !== '') {
                        $contatos[] = ['tipo' => 'email', 'valor' => trim($email), 'fonte' => $fonte,
                            'cidade' => null, 'uf' => null, 'visto_em' => null];
                    }
                }
            }
        }

        return $contatos;
    }
}
