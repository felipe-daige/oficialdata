<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaLote;
use App\Services\Api\BuscaNacional\PainelBuscaNacional;
use App\Services\Api\BuscaNacional\ProjecaoBuscaNacional;
use App\Services\Api\BuscaNacional\ResultadoBuscaNacional;
use App\Services\Investigacao\Cruzamento\EnderecoMaisProvavel;
use App\Services\Investigacao\Cruzamento\ExtratorAtomos;
use App\Support\AccountContext;
use App\Support\Mapas\EnderecoTexto;
use App\Support\TelefoneBr;
use Illuminate\Support\Arr;

/** Recorte do lote autorizado. Não consulta o histórico da pessoa nem devolve blocos brutos. */
final class LoteEstudio
{
    public function __construct(
        private readonly ExtratorAtomos $extrator,
        private readonly ProjecaoBuscaNacional $projecao,
        private readonly PainelBuscaNacional $painel,
        private readonly ResultadoBuscaNacional $resultado,
        private readonly FamiliasLoteEstudio $familias,
        private readonly MatriculaLoteEstudio $matricula,
        private readonly RuralLoteEstudio $rural,
    ) {}

    public function ler(ConsultaLote $lote): array
    {
        $dados = $contatos = $tribunais = [];
        $data = null;
        $nacional = PainelBuscaNacional::ehBuscaNacional($lote);
        $resultados = $lote->resultados()->get(['id', 'consulta_lote_id', 'status', 'resultado_dados', 'consultado_em']);
        foreach ($resultados as $linha) {
            $blocos = (array) $linha->resultado_dados;
            $dados += $blocos;
            $data ??= $linha->consultado_em;
            if (! $nacional) {
                array_push($contatos, ...$this->contatos($blocos));
                $fontes = $lote->fontes_selecionadas ?? array_keys($blocos);
                array_push($tribunais, ...$this->projecao->avulsas($fontes, $blocos));
            }
        }
        if ($nacional) {
            $projetados = $this->projecao->projetar($lote, $dados, $data)['tribunais'];
            $tribunais = array_filter($projetados, fn ($t) => $t['estado'] !== 'nao_executado');
        }
        $andamento = $this->painel->andamento($lote, $dados, $tribunais);
        $resultado = $this->resultado->consolidar($tribunais, $dados);
        $porFonte = array_column($andamento, null, 'fonte');
        $processos = [];
        foreach ($resultado['processos'] as $processo) {
            $origens = array_map(fn ($fonte) => $porFonte[$fonte], $processo['fontes']);
            // O CNJ pode vir de dois graus ou até de outro tribunal. Nunca atribuir um grau por inferência.
            $graus = array_unique(array_column(array_filter($origens, fn ($o) => $o['sigla'] === $processo['sigla']), 'grau'));
            $processos[] = Arr::only($processo, ['numero', 'ano', 'classe', 'assunto', 'orgao', 'distribuicao']) + [
                'tribunal' => $processo['sigla'], 'grau' => count($graus) === 1 ? reset($graus) : null,
                'fonte' => $processo['fontes'][0] ?? ($processo['bndt'] ? 'bndt' : null),
            ];
        }

        $tipos = array_count_values(array_column($contatos, 'tipo'));
        $falhas = $inconclusivos = [];
        $feitas = 0;
        foreach ($andamento as $pesquisa) {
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
            'falhas' => $falhas, 'inconclusivos' => $inconclusivos,
        ];

        $familias = $this->familias->ler($lote->user_id, $resultados);
        if ($resultados->count() === 1 && (isset($dados['registradores_matricula']) || isset($dados['registradores_matricula_direta']))) {
            $matricula = $this->matricula->ler($resultados->first(), app(AccountContext::class));
            if ($matricula) {
                $familias['matricula'] = $matricula;
            }
        }
        if ($resultados->count() === 1 && ($rural = $this->rural->ler($dados))) {
            $familias['rural'] = $rural;
        }
        $resumo += $familias['resumo'];

        return compact('contatos', 'processos', 'resumo') + $familias;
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
