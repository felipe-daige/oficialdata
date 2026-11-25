<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Documento;
use App\Support\Oab;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** API do portal oficial, com filtro estrito SAJPG/SAJSG. docs/provedores/tjba/sistemas.md. */
class TjbaSajProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'tjba_saj';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (! config('consultas.providers.tjba_saj.habilitado', false)) {
            return $this->resposta('fatal', 'A consulta ao legado SAJ do TJBA está desabilitada.');
        }
        $sistema = match ($slug) {
            'tjba-saj/primeiro-grau' => 'SAJPG',
            'tjba-saj/segundo-grau' => 'SAJSG',
            default => null,
        };
        if ($sistema === null) {
            return $this->resposta('fatal', 'Grau SAJ do TJBA inválido.');
        }
        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? ''));
        $doc = Documento::normalizar((string) ($params['documento'] ?? ''));
        $oab = trim((string) ($params['oab'] ?? ''));
        $nome = trim((string) ($params['nome_parte'] ?? ''));
        if ($numero !== '') {
            if (strlen($numero) !== 20 || substr($numero, 13, 3) !== '805') {
                return $this->resposta('fatal', 'Informe um número CNJ do TJBA.');
            }
            $path = 'numProcessoCnj/'.$numero;
        } elseif ($doc !== '') {
            if (! preg_match('/^\d{11}(?:\d{3})?$/', $doc)) {
                return $this->resposta('fatal', 'Informe CPF ou CNPJ numérico.');
            }
            $path = 'cpfCnpj/'.$doc;
        } elseif ($oab !== '') {
            $inscricao = Oab::de($oab);
            if ($inscricao === null) {
                return $this->resposta('fatal', 'Informe a UF e o número da OAB.');
            }
            // Medido: 173477 isolado = 204; 173477SP = 192 SAJ; SP173477 = SAIPRO.
            $path = 'numOab/'.$inscricao->paraEsaj();
        } elseif ($nome !== '' && mb_strlen($nome) <= 200 && count(preg_split('/\s+/', $nome)) >= 2) {
            $path = 'nomeParte/'.rawurlencode($nome);
        } else {
            return $this->resposta('fatal', 'Informe número, CPF/CNPJ, nome completo ou OAB.');
        }

        // 🔴 Os dois graus pedem a MESMA URL (`cpfCnpj/{doc}`, ver abaixo): se o outro grau acabou de
        // ficar sem resposta nela, esta chamada esperaria os mesmos 45 s para falhar igual. Medido
        // na campanha da busca nacional (22/11/2026): até 241 s por busca, nenhum resgate.
        $marca = 'tjba_saj:sem_resposta:'.sha1($path);
        $falhouNoOutro = Cache::get($marca);
        if (is_string($falhouNoOutro) && $falhouNoOutro !== $slug) {
            return $this->resposta('retry', 'A API do TJBA não respondeu à pesquisa.');
        }

        $paginas = [];
        $response = $this->get($path);
        if ($response === null || ! in_array($response->status(), [200, 204], true)) {
            Cache::put($marca, $slug, 120);

            return $this->resposta('retry', 'A API do TJBA não respondeu à pesquisa.');
        }
        Cache::forget($marca);
        $paginas[] = $this->evidencia($path, $response);
        if ($response->status() === 204) {
            return $this->resposta('nao_encontrado', 'Nenhum processo deste alvo no acervo SAJ consultado.', paginas: $paginas, http: 204);
        }
        if (strlen($response->body()) > (int) config('consultas.providers.tjba_saj.max_bytes', 5000000)) {
            return $this->resposta('retry', 'A resposta excedeu o limite de leitura. Refine a pesquisa.');
        }
        $lista = $response->json();
        if (! is_array($lista) || ! array_is_list($lista)) {
            return $this->resposta('retry', 'A API do TJBA devolveu uma lista não reconhecida.');
        }
        foreach ($lista as $item) {
            if (! is_array($item) || ! is_string($item['sistemaOrigem'] ?? null)
                || ! is_string($item['numProcessoCnj'] ?? null) || ! is_string($item['id'] ?? null)) {
                return $this->resposta('retry', 'A API do TJBA devolveu registros não reconhecidos.');
            }
        }
        // 🔴 Quantos o tribunal listou ANTES do nosso recorte por sistema. Sem este número os dois
        // desfechos abaixo eram o mesmo `nao_encontrado`, e o segundo virava "nada consta" sobre uma
        // resposta em que a origem LISTOU o documento — só que em outro sistema dela.
        $naRelacao = count($lista);
        $lista = array_values(array_filter($lista, fn ($r) => $r['sistemaOrigem'] === $sistema));
        // 🔴 Medido em 2026-11-07: o `path` é `cpfCnpj/{doc}` IGUAL para os dois graus — uma só
        // resposta da origem carrega SAJPG e SAJSG, e cada fonte descarta as linhas da outra. O
        // mesmo CNPJ devolveu 24 linhas no 1º grau e 3 no 2º, da MESMA relação. Publicar o número
        // descartado é o que permite o card dizer "24 aqui, 3 em outro acervo deste tribunal" em
        // vez de deixar o recorte passar por acervo inteiro.
        $noutroSistema = $naRelacao - count($lista);
        if ($numero !== '') {
            foreach ($lista as $registro) {
                if (preg_replace('/\D/', '', $registro['numProcessoCnj']) !== $numero) {
                    return $this->resposta('retry', 'A API não confirmou o número solicitado.');
                }
            }
        }
        if ($lista === []) {
            // A origem respondeu `200` COM relação: ela conhece este documento. Dizer Negativa aqui
            // afirmaria ausência de processo sobre uma busca que deu resultado, e é o que explica a
            // oscilação medida em 06/11/2026 (mesmo CNPJ: 4 processos, depois "nada consta").
            if ($naRelacao > 0) {
                return $this->resposta('sucesso', 'A relação do tribunal não traz processo deste alvo no acervo consultado.',
                    ['relacao_outro_sistema' => $naRelacao], paginas: $paginas);
            }

            return $this->resposta('nao_encontrado', 'Nenhum processo deste alvo no acervo SAJ consultado.', paginas: $paginas);
        }
        $total = count($lista);
        $limite = max(1, (int) config('consultas.providers.tjba_saj.max_processos', 2000));
        $fichas = ($params['somente_relacao'] ?? false) ? 0 : max(1, (int) config('consultas.providers.tjba_saj.max_fichas', 10));
        $processos = [];
        foreach (array_slice($lista, 0, $limite) as $i => $registro) {
            if (($registro['segredoJustica'] ?? 'N') !== 'N' || (int) ($registro['nivelSigilo'] ?? 0) > 0) {
                return $this->resposta('indeterminado', 'A API indicou restrição de acesso. Consulte o tribunal com acesso autorizado.');
            }
            $p = $this->registro($registro);
            if ($nome !== '' && $numero === '' && $doc === '' && $oab === '') {
                $p['busca_nominal'] = true;
                $p['identidade_confirmada'] = false;
            }
            if ($i < $fichas && preg_match('/^[A-Za-z0-9]+$/', $registro['id'])) {
                $pathDetalhes = $registro['id'].'/detalhes';
                $detalhes = $this->get($pathDetalhes);
                $data = $detalhes?->status() === 200 && strlen($detalhes->body()) <= (int) config('consultas.providers.tjba_saj.max_bytes', 5000000)
                    ? $detalhes->json() : null;
                if (is_array($data) && is_array($data['movimentacoes'] ?? null) && is_array($data['partes'] ?? null)) {
                    $paginas[] = $this->evidencia($pathDetalhes, $detalhes);
                    $movs = [];
                    foreach ($data['movimentacoes'] as $mov) {
                        if (! is_array($mov) || ! is_string($mov['dataMovimento'] ?? null) || ! is_string($mov['descricao'] ?? null)) {
                            return $this->resposta('retry', 'A API do TJBA devolveu movimentações não reconhecidas.');
                        }
                        $movs[] = ['data' => $mov['dataMovimento'], 'movimento' => $mov['descricao']];
                    }
                    $p['ultimas_movimentacoes'] = $movs;
                    $p['total_movimentacoes'] = count($movs);
                    $p['movimentacoes_nao_servidas'] = false;
                    $p['partes'] = $this->partes($data['partes']);
                    $documentos = $this->partesDocumentos($data['partes']);
                    if ($documentos !== []) {
                        $p['partes_documentos'] = $documentos;
                    }
                } elseif ($numero !== '') {
                    // A ficha por número precisa da trilha; falha não é processo sem eventos.
                    return $this->resposta('retry', 'A API do TJBA não entregou os detalhes do processo.', paginas: $paginas);
                }
            }
            $processos[] = $p;
        }

        return $this->resposta('sucesso', data: ['processos' => $processos, 'pagina_atual' => 1,
            'paginas' => 1, 'total_encontrado' => $total, 'relacao_truncada' => $total > $limite,
            'fichas_truncadas' => count(array_filter($processos, fn ($p) => $p['movimentacoes_nao_servidas'])),
            'relacao_outro_sistema' => $noutroSistema,
            'acervo_historico' => true], paginas: $paginas);
    }

    private function registro(array $r): array
    {
        return ['processo' => $r['numProcessoCnj'], 'codigo' => $r['id'],
            'sistema_origem' => $r['sistemaOrigem'], 'grau' => $r['sistemaOrigem'] === 'SAJSG' ? 2 : 1,
            'classe' => $r['classe'] ?? '', 'assunto' => $r['assunto'] ?? '',
            'foro' => $r['descComarca'] ?? '', 'vara' => $r['distribuicao'] ?? '',
            'distribuicao' => $r['dataDistribuicao'] ?? '', 'valor_acao' => $r['valorCausa'] ?? null,
            'partes' => $this->partes($r['partes'] ?? []), 'acervo_historico' => true,
            // 🔴 O item da RELAÇÃO traz o mesmo conjunto de campos da ficha, `cpfCnpj` incluído
            // (medido em 06/11/2026), então a conferência de homônimo não custa chamada extra.
            'partes_documentos' => $this->partesDocumentos((array) ($r['partes'] ?? [])) ?: null,
            'movimentacoes_nao_servidas' => true];
    }

    private function get(string $path): ?Response
    {
        try {
            return Http::acceptJson()->connectTimeout(10)
                ->timeout((int) config('consultas.providers.tjba_saj.timeout', 45))
                ->get($this->base().'/'.$path);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return null;
        }
    }

    private function partes(array $partes): array
    {
        return array_values(array_map(fn ($p) => ['nome' => (string) ($p['nomeParte'] ?? ''),
            'tipo' => (string) ($p['tipoParte'] ?? ''), 'representantes' => empty($p['nomeAdvogado']) ? [] : [['nome' => $p['nomeAdvogado']]]],
            array_filter($partes, 'is_array')));
    }

    /**
     * O documento que a PRÓPRIA origem publica na parte — e só ele.
     *
     * 🔴 Medido em 06/11/2026: cada parte de `{id}/detalhes` vem com `cpfCnpj`, `rg`, `nomeMae`,
     * `endereco`, `cep`, `bairro`, `codMunicipio`, `cidade`, `complemento` e `uf`. Era o
     * `cpfCnpj` que faltava para homologar o eixo por documento (nenhum positivo havia saído da
     * SAJ em data nenhuma), e ele estava sendo descartado na entrada por `partes()`.
     *
     * 🔴 **Decisão do Felipe em 06/11/2026: conservar SOMENTE o `cpfCnpj`.** RG, nome da mãe e
     * endereço de terceiro não entram — descartá-los aqui é a proteção, e não há consumidor que
     * os peça. Quem for acrescentar campo desta ficha ao acervo precisa de decisão nova.
     *
     * Mascaramento igual ao do `TjmtProcessoMapper`: CNPJ inteiro (é o que deixa a
     * `ConferenciaParteDistribuicao` dizer "confirmado"), CPF mascarado com o `prefixo` à mostra,
     * que é o bastante para descartar homônimo sem publicar documento de pessoa física.
     *
     * @param  array<int, mixed>  $partes
     * @return array<int, array<string, mixed>>
     */
    private function partesDocumentos(array $partes): array
    {
        $saida = [];

        foreach (array_filter($partes, 'is_array') as $parte) {
            $documento = preg_replace('/\D/', '', (string) ($parte['cpfCnpj'] ?? ''));

            if (! in_array(strlen((string) $documento), [11, 14], true)) {
                continue;
            }

            $advogado = trim((string) ($parte['nomeAdvogado'] ?? ''));

            $saida[] = array_filter([
                'nome' => trim((string) ($parte['nomeParte'] ?? '')),
                'polo' => trim((string) ($parte['tipoParte'] ?? '')),
                'documento' => strlen($documento) === 14 ? $documento : null,
                'documento_mascarado' => strlen($documento) === 11
                    ? '***.'.substr($documento, 3, 3).'.'.substr($documento, 6, 3).'-**' : null,
                'prefixo' => substr($documento, 0, 3),
                'advogados' => $advogado !== '' ? [$advogado] : [],
            ], fn ($v) => $v !== null);
        }

        return $saida;
    }

    private function base(): string
    {
        return rtrim((string) config('consultas.providers.tjba_saj.url', 'https://consultaprocessualapi.tjba.jus.br/api/processos'), '/');
    }

    private function evidencia(string $path, Response $response): array
    {
        $body = $response->body();

        return ['titulo' => 'TJBA: consulta do acervo SAJ', 'url' => $this->base().'/'.$path,
            'metodo' => 'GET', 'params' => [], 'http' => $response->status(), 'bytes' => strlen($body),
            'sha256' => hash('sha256', $body), 'formato' => 'json', 'corpo' => $body];
    }

    private function resposta(string $status, ?string $mensagem = null, array $data = [], array $paginas = [], int $http = 200): RespostaProvider
    {
        return new RespostaProvider($status, $http, ['data' => [$data + ['processos' => [], 'acervo_historico' => true]]],
            $mensagem, billable: false, price: 0.0, paginas: $paginas,
            origemRespondeu: in_array($status, ['sucesso', 'nao_encontrado'], true) ? true : null);
    }
}
