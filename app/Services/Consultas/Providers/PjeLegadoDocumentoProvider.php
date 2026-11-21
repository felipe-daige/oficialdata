<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeLegado\RichFacesPje;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use DOMElement;
use DOMXPath;

/**
 * Consulta pública do PJe 1.x por número **e por CPF/CNPJ** — extraído do TJCE em 14/11/2026, quando
 * AP, MA e RO mostraram a mesma tela (medição em docs/provedores/tribunais/estados.md).
 *
 * ## Busca por documento (medida no TJCE em 13/11/2026; AP, MA e RO em 14/11/2026)
 *
 * - o campo `fPP:dpDec:documentoParte` só acha o documento **com pontuação**. Dígitos crus voltam a
 *   tabela vazia, sem mensagem — igual a um "nada consta". Por isso o documento sai sempre por
 *   `Documento::formatar`;
 * - a relação para em **30**, os mais antigos, e a origem AVISA ("somente os 30 primeiros", num
 *   `div.alert`). O filtro de data de autuação funciona, então a relação cortada é dividida por data
 *   até cada fatia caber, como no TRF1 e no PJe do TJBA. Dia único acima de 30, orçamento ou tempo
 *   esgotados viram período pendente declarado, nunca ausência;
 * - captcha carregado e DESLIGADO (`executarReCaptcha(){ if (false) …}`); se religar, a fatia falha.
 *
 * Config por portal em `consultas.providers.{chaveConfig()}`: `habilitado`, `busca_documento`,
 * `max_buscas`, `max_fichas`, `tempo_max_s`, `pausa_retentativa_ms`, `pausa_entre_requisicoes_ms`.
 */
abstract class PjeLegadoDocumentoProvider extends PjeLegadoPorNumeroProvider
{
    private const CAMPO_DOCUMENTO = 'fPP:dpDec:documentoParte';

    /** Linhas que a consulta pública mostra por busca. */
    private const TETO = 30;

    private float $inicio = 0.0;

    /**
     * Graus em que a busca por CPF/CNPJ está provada. Grau não herda cobertura do outro.
     *
     * @return list<int>
     */
    abstract protected function grausComDocumento(): array;

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if (trim((string) ($params['processo'] ?? '')) !== '' || $documento === '') {
            return parent::consultar($slug, $params);
        }

        return $this->porDocumento($slug, $documento, $params);
    }

    private function cfg(string $chave, mixed $padrao = null): mixed
    {
        return config('consultas.providers.'.$this->chaveConfig().'.'.$chave, $padrao);
    }

    private function porDocumento(string $slug, string $documento, array $params): RespostaProvider
    {
        $instancia = $this->instancias()[$slug] ?? null;
        $graus = $this->grausComDocumento();

        if ($instancia === null || ! in_array($instancia['grau'], $graus, true)
            || ! $this->cfg('habilitado', false)
            || ! $this->cfg('busca_documento', false)) {
            return $this->resposta('fatal', "A busca por CPF/CNPJ no PJe do {$this->sigla()} está disponível só no "
                .implode(' e ', array_map(fn (int $g) => $g.'º', $graus)).' grau.');
        }
        if (! preg_match('/^\d{11}(?:\d{3})?$/', $documento)) {
            return $this->resposta('fatal', 'Informe CPF ou CNPJ numérico.');
        }
        if (Egresso::para($instancia['ponto'])->recusa()) {
            return $this->resposta('retry', "A saída de rede para o {$this->sigla()} está recusada pela operação.");
        }

        $this->inicio = microtime(true);
        $pendentes = [];
        $raiz = null;
        $lista = $this->particionar($instancia, (string) Documento::formatar($documento), $pendentes, $buscas, $raiz);

        if ($lista === [] && $pendentes !== []) {
            return $this->resposta('retry', "O PJe do {$this->sigla()} não confirmou uma pesquisa completa por documento. Tente novamente.");
        }

        $teto = ($params['somente_relacao'] ?? false) ? 0 : max(0, (int) $this->cfg('max_fichas', 3));
        foreach ($lista as $i => $p) {
            $p += ['grau' => $instancia['grau'], 'sistema_origem' => 'PJe', 'identidade_confirmada' => true];
            if ($i < $teto && ! $this->tempoEsgotado()) {
                // Ficha que não abre mantém a linha da relação: o processo existe, só sem a trilha.
                $p = $this->tentar(fn () => $this->comFicha($instancia, $p)) ?? $p;
            }
            $lista[$i] = $p;
        }

        return $this->resposta($lista === [] ? 'nao_encontrado' : 'sucesso', null, ['data' => [[
            'processos' => $lista, 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => count($lista),
            'relacao_truncada' => $pendentes !== [], 'periodos_pendentes' => $pendentes,
            'relacao_raiz' => $raiz, 'buscas_realizadas' => $buscas,
            'fichas_truncadas' => count(array_filter($lista, fn ($p) => $p['movimentacoes_nao_servidas'] ?? true)),
        ]]]);
    }

    /**
     * Relação inteira por documento, dividindo a data de autuação enquanto a origem avisar o corte.
     * Mais recente primeiro: se o orçamento acabar, o que fica pendente é o acervo antigo.
     *
     * @param  array{grau: int, contexto: string, ponto: string}  $instancia
     * @param  list<array{de: string, ate: string, declarados: ?int, entregues: int, limitada: ?bool, motivo: string}>  $pendentes
     * @return list<array<string, mixed>>
     */
    private function particionar(array $instancia, string $documento, array &$pendentes, ?int &$buscas, ?array &$raiz): array
    {
        $orcamento = max(1, (int) $this->cfg('max_buscas', 12));
        $hoje = new \DateTimeImmutable(now('America/Sao_Paulo')->toDateString());
        $buscas = 0;
        $pilha = [[null, null]];
        $achados = [];

        while ($pilha !== []) {
            [$de, $ate] = array_pop($pilha);

            $r = null;
            for ($t = 1; $t <= 3 && $r === null && $buscas < $orcamento && ! $this->tempoEsgotado(); $t++) {
                $buscas++;
                try {
                    $r = $this->buscarDocumento($instancia, $documento, $de, $ate);
                } catch (\Throwable) {
                    if ($t < 3) {
                        usleep(1000 * $t * max(0, (int) $this->cfg('pausa_retentativa_ms', 3000)));
                    }
                }
            }

            if ($r === null) {
                $pendentes[] = $this->pendente($de, $ate, $hoje, null, 0, null, $t > 1 ? 'falhou' : 'nao_pesquisado');

                continue;
            }
            if ($de === null) {
                $raiz = ['declarados' => $r['total'], 'limitada' => $r['limitada']];
            }
            foreach ($r['lista'] as $p) {
                $achados[$p['processo']] = $p;
            }
            if (! $r['limitada']) {
                continue;
            }

            $de ??= new \DateTimeImmutable('1900-01-01');
            $ate ??= $hoje;
            if ($de == $ate) {
                $pendentes[] = $this->pendente($de, $ate, $hoje, $r['total'], count($r['lista']), true, 'contado');

                continue;
            }
            $meio = $de->modify('+'.intdiv((int) $de->diff($ate)->days, 2).' days');
            $pilha[] = [$de, $meio];
            $pilha[] = [$meio->modify('+1 day'), $ate];
        }

        return array_values($achados);
    }

    /** @return array{de: string, ate: string, declarados: ?int, entregues: int, limitada: ?bool, motivo: string} */
    private function pendente(?\DateTimeImmutable $de, ?\DateTimeImmutable $ate, \DateTimeImmutable $hoje,
        ?int $declarados, int $entregues, ?bool $limitada, string $motivo): array
    {
        return [
            'de' => ($de ?? new \DateTimeImmutable('1900-01-01'))->format('Y-m-d'),
            'ate' => ($ate ?? $hoje)->format('Y-m-d'),
            'declarados' => $declarados, 'entregues' => $entregues, 'limitada' => $limitada, 'motivo' => $motivo,
        ];
    }

    /**
     * Uma pesquisa = sessão nova de formulário. O aviso de corte mora num `div.alert` (não nas
     * `rich-messages`); qualquer outra mensagem é falha da fatia, e zero só vale com a tabela
     * presente e o rótulo sem número, como na busca por número.
     *
     * @param  array{grau: int, contexto: string, ponto: string}  $instancia
     * @return array{total: int, limitada: bool, lista: list<array<string, mixed>>}
     */
    private function buscarDocumento(array $instancia, string $documento, ?\DateTimeImmutable $de, ?\DateTimeImmutable $ate): array
    {
        $pje = $this->pje($instancia);
        $f = $pje->formulario();
        if (! preg_match('/function executarReCaptcha\(\)\s*\{\s*if \(false\)/', $f['html'])) {
            throw new \RuntimeException("O PJe do {$this->sigla()} ligou o captcha da consulta pública.");
        }

        $campos = $f['campos'];
        $campos[self::CAMPO_DOCUMENTO] = $documento;
        foreach (['Inicio' => $de, 'Fim' => $ate] as $lado => $data) {
            if ($data !== null) {
                $campos["fPP:dataAutuacaoDecoration:dataAutuacao{$lado}InputDate"] = $data->format('d/m/Y');
                $campos["fPP:dataAutuacaoDecoration:dataAutuacao{$lado}InputCurrentDate"] = $data->format('m/Y');
            }
        }
        $campos += ['AJAXREQUEST' => '_viewRoot', 'AJAX:EVENTS_COUNT' => '1', $f['botao'] => $f['botao']];

        $html = $pje->request($f['acao'], $campos);
        if (str_contains($html, 'content="redirect"')) {
            throw new \RuntimeException('A origem encerrou a sessão da pesquisa.');
        }

        $x = RichFacesPje::dom($html);
        if (RichFacesPje::semResultadoDeclarado($x)) {
            return ['total' => 0, 'limitada' => false, 'lista' => []];
        }
        if (trim(RichFacesPje::mensagens($x)) !== '') {
            throw new \RuntimeException('O PJe devolveu mensagem na pesquisa.');
        }
        if (! $x->query('//table[@id="fPP:processosTable"]')->item(0) instanceof DOMElement) {
            throw new \RuntimeException('Tabela de processos ausente.');
        }

        // `alert-info` é o aviso fixo da página ("não retornará resultado em caso de informações
        // prestadas incorretamente"); o corte e os erros vêm em `alert-danger`.
        $aviso = RichFacesPje::texto($x->query('//div[contains(@class,"alert-danger")]')->item(0));
        $limitada = str_contains($aviso, 'somente os '.self::TETO.' primeiros');
        if ($aviso !== '' && ! $limitada) {
            throw new \RuntimeException('O PJe devolveu um aviso desconhecido na pesquisa.');
        }

        $lista = $pje->relacao($x, $this->padraoCnj(), fn (DOMElement $linha, DOMXPath $x) => $this->daLinha($linha, $x));
        $total = RichFacesPje::totalDeclarado($x, $lista);
        if (count($lista) !== $total || $total > self::TETO) {
            throw new \RuntimeException('A relação do PJe não fecha com o total declarado.');
        }

        return ['total' => $total, 'limitada' => $limitada, 'lista' => $lista];
    }

    /**
     * O que a relação já publica, para a linha sem ficha não sair só com o número: a 2ª célula traz
     * a classe, `SIGLA NÚMERO - Assunto` e "ATIVO X PASSIVO"; a 3ª, o último ato com data.
     *
     * @return array<string, mixed>
     */
    private function daLinha(DOMElement $linha, DOMXPath $x): array
    {
        $celulas = $x->query('./td', $linha);
        $celula = $celulas->item(1);
        if (! $celula instanceof DOMElement) {
            return [];
        }

        $titulo = RichFacesPje::texto($x->query('.//b', $celula)->item(0));
        $classe = '';
        $partes = '';
        $depoisDoLink = false;
        foreach ($celula->childNodes as $no) {
            if ($no instanceof DOMElement && $no->tagName === 'a') {
                $depoisDoLink = true;

                continue;
            }
            $texto = trim(preg_replace('/\s+/u', ' ', $no->textContent) ?? '');
            if ($depoisDoLink) {
                $partes .= ($partes === '' ? '' : ' ').$texto;
            } else {
                $classe .= ($classe === '' ? '' : ' ').$texto;
            }
        }

        $extra = array_filter([
            'classe' => trim($classe),
            'assunto' => str_contains($titulo, ' - ') ? trim(substr($titulo, strpos($titulo, ' - ') + 3)) : '',
            'partes' => trim($partes),
        ], fn ($v) => $v !== '');

        $ultimo = RichFacesPje::texto($celulas->item(2));
        if (preg_match('/^(.*?)\s*\((\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2})\)$/u', $ultimo, $m)) {
            $extra['ultimas_movimentacoes'] = [['data' => $m[2], 'movimento' => trim($m[1])]];
        }

        return $extra;
    }

    private function tempoEsgotado(): bool
    {
        return microtime(true) - $this->inicio > max(1, (int) $this->cfg('tempo_max_s', 150));
    }
}
