<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;

/**
 * PJe — consulta pública processual, pelo container de RPA.
 *
 * Contrato e medições: `docs/plataforma/rpa/pje-consulta-publica.md`.
 *
 * ## Por que este provider existe, sendo que já há o `EsajProvider`
 *
 * O e-SAJ devolve HTML pronto a `curl` e por isso é lido do próprio `app-1`. O PJe **não pode**:
 * o botão de busca faz `A4J.AJAX.Submit` SEM `reRender`, então o RichFaces responde apenas com o
 * painel de mensagens e a tabela de resultados nunca chega.
 *
 * 🔴 **O sintoma engana, e é a razão de este docblock existir.** Um POST sem `AJAXREQUEST` renderiza
 * a página inteira com a listagem PADRÃO — 18.509.891 linhas no TJMG. Parece filtro ignorado; é a
 * ação de busca que não rodou. Filtrar por NOME devolve o mesmo total, que é como se prova que o
 * problema é o submit e não o nome do campo. Quem tentar "simplificar" isto para HTTP direto vai
 * reencontrar exatamente este número.
 *
 * ## O contrato de saída é o MESMO do e-SAJ e da InfoSimples, de propósito
 *
 * `data[0].processos[]`, com `total_encontrado`, `paginas` e `fichas_truncadas`. É o que faz
 * `ProcessosDeRelacaoSimples`, `PersistenciaProcessos` e o `TribunalRouter` funcionarem sem uma
 * linha de mudança — e o que torna a troca de origem reversível.
 *
 * ## Custo
 *
 * `billable: false`, `price: 0.0`. A origem é pública e o captcha está DESLIGADO nos tribunais
 * configurados (medido). ⚠️ Se um tribunal ligar o reCAPTCHA, o container recusa com
 * `CAPTCHA_VISIVEL` em vez de devolver a listagem inteira — porque entregar 18 milhões de linhas
 * como "os processos da parte" é pior do que falhar, e porque a fonte deixaria de ser R$ 0,00 sem
 * ninguém perceber.
 */
class PjeProvider implements ConsultaProvider
{
    public function __construct(private RpaClient $rpa) {}

    public function nome(): string
    {
        return 'pje';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tribunal = $this->tribunalDoSlug($slug);

        if ($tribunal === null) {
            return $this->falha('slug fora do padrão `pje/{tribunal}`: '.$slug);
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? ''));
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? ''));

        if ($numero !== '') {
            return $this->porNumero($tribunal, $numero);
        }

        if ($documento !== '') {
            return $this->porDocumento($tribunal, $documento, (bool) ($params['fichas'] ?? true));
        }

        return $this->falha('informe `processo` (número CNJ) ou `documento` (CPF/CNPJ da parte)');
    }

    /** UM processo pelo número — o caminho do monitoramento de movimentações. */
    private function porNumero(string $tribunal, string $numero): RespostaProvider
    {
        $r = $this->rpa->pjeProcessoPorNumero($tribunal, $numero);

        if (($r['estado'] ?? '') === 'VAZIO') {
            return $this->vazio(['pagina_atual' => 1, 'paginas' => 0, 'total_encontrado' => 0, 'fichas_truncadas' => 0, 'processos' => []],
                'O tribunal não encontrou este processo na consulta pública.');
        }

        if (($r['estado'] ?? '') !== 'SUCESSO' || ! is_array($r['processo'] ?? null)) {
            return $this->doContainer($r);
        }

        return $this->sucesso([
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => 1,
            'fichas_truncadas' => 0,
            'processos' => [$this->registro($r['processo'])],
        ]);
    }

    /** Relação de processos da parte, com as fichas abertas até o teto do container. */
    private function porDocumento(string $tribunal, string $documento, bool $abrirFichas): RespostaProvider
    {
        $r = $this->rpa->pjeProcessosPorDocumento($tribunal, $documento, $abrirFichas);

        if (($r['estado'] ?? '') === 'VAZIO') {
            return $this->vazio(['pagina_atual' => 1, 'paginas' => 0, 'total_encontrado' => 0, 'fichas_truncadas' => 0, 'processos' => []],
                'Nenhum processo encontrado para este documento neste tribunal.');
        }

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            return $this->doContainer($r);
        }

        $total = (int) ($r['total'] ?? 0);
        $fichas = is_array($r['processos'] ?? null) ? $r['processos'] : [];
        $relacao = is_array($r['relacao'] ?? null) ? $r['relacao'] : [];

        // Ficha aberta é sempre melhor que linha de relação. Quando `abrirFichas` é false (o caminho
        // barato da vigilância de parte), o registro sai da relação — com o que ela tem, e sem
        // fingir que tem mais.
        $processos = $fichas !== []
            ? array_map(fn (array $f) => $this->registro($f), $fichas)
            : array_map(fn (array $l) => $this->daRelacao($l), $relacao);

        return $this->sucesso([
            'pagina_atual' => 1,
            // 🔴 CORRIGIDO em 2026-09-11. Dizia "a origem devolve tudo de uma vez e declara o total", e
            // o INSS no TRF1 voltou com 30 — o número que a tela pública EXIBE, não o acervo (oito
            // medições, oito vezes 30). `paginas = 1` é o que o robô lê, não afirmação de completude;
            // quem trata o limite é `PjeProcessosFonteBase::LIMITE_DA_TELA`.
            'paginas' => 1,
            'total_encontrado' => $total,
            'fichas_truncadas' => (int) ($r['fichas_truncadas'] ?? 0),
            'processos' => $processos,
        ]);
    }

    /**
     * Ficha do container → registro no shape que as fontes já sabem ler.
     *
     * ⚠️ `polo_ativo` e `polo_passivo` vêm como LINHAS DE TEXTO, não objetos — é o que a tela do PJe
     * entrega, com nome, documento mascarado e papel na mesma string. Normalizar em campos exigiria
     * um parser de nome de parte, que erra em nome composto e em razão social com vírgula. A linha
     * crua é honesta e o cliente lê exatamente o que o tribunal publicou.
     *
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function registro(array $f): array
    {
        return array_filter([
            'numero_processo' => $f['numero'] ?? null,
            'classe' => $f['classe'] ?? null,
            'assunto' => $f['assunto'] ?? null,
            'orgao_julgador' => $f['orgao'] ?? null,
            'jurisdicao' => $f['jurisdicao'] ?? null,
            'data_distribuicao' => $f['distribuicao'] ?? null,
            'polo_ativo' => $f['polo_ativo'] ?? [],
            'polo_passivo' => $f['polo_passivo'] ?? [],
            'movimentacoes' => $f['movimentos'] ?? [],
            'documentos' => $f['documentos'] ?? [],
            'url' => $f['url'] ?? null,
            /*
             * 🔴 A JANELA. A consulta pública do PJe corta os movimentos em 15 e não oferece
             * paginação para o resto — medido em 6 processos do TJMG com 43, 156, 99, 106, 71 e 16
             * movimentos declarados: todos exibiram 15. Sem este campo, uma trilha decepada fica
             * indistinguível de uma completa, e a tela afirma "15 movimentações" sobre um processo
             * que tem 156. Mesmo contrato que a família e-SAJ usa na porta do eproc.
             */
            'janela' => $f['janela'] ?? null,
            // Ficha que falhou vem com `erro` no lugar dos campos: preservar o motivo é o que
            // impede a linha de parecer um processo sem movimentação.
            'erro' => $f['erro'] ?? null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** @param array<string, mixed> $l @return array<string, mixed> */
    private function daRelacao(array $l): array
    {
        return array_filter([
            'numero_processo' => $l['numero'] ?? null,
            'resumo' => $l['resumo'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** `pje/tjmg` → `tjmg`. */
    private function tribunalDoSlug(string $slug): ?string
    {
        $partes = explode('/', trim($slug, '/'));

        return ($partes[0] ?? '') === 'pje' && ($partes[1] ?? '') !== '' ? strtolower($partes[1]) : null;
    }

    /**
     * Falha vinda do CONTAINER, preservando o código que ele declarou.
     *
     * 🔴 `CAPTCHA_VISIVEL` aqui não é defeito nosso: é o tribunal tendo ligado o reCAPTCHA. Chega
     * como `retry` e não como `nao_encontrado` — dizer "nada consta" porque um captcha apareceu
     * apagaria do acervo processos que existem.
     *
     * @param  array<string, mixed>  $r
     */
    private function doContainer(array $r): RespostaProvider
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
        $mensagem = (string) ($r['mensagem'] ?? $r['erro'] ?? 'o container não concluiu a consulta');

        return new RespostaProvider(
            'retry',
            (int) ($r['http'] ?? 502),
            ['data' => [], 'codigo' => $codigo],
            "PJe: {$mensagem} ({$codigo})",
            billable: false,
            price: 0.0,
        );
    }

    /** @param array<string, mixed> $data */
    private function sucesso(array $data): RespostaProvider
    {
        return new RespostaProvider('sucesso', 200, ['data' => [$data]], billable: false, price: 0.0);
    }

    /** @param array<string, mixed> $data */
    private function vazio(array $data, string $mensagem): RespostaProvider
    {
        return new RespostaProvider('nao_encontrado', 200, ['data' => [$data]], $mensagem, billable: false, price: 0.0);
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('erro', 400, ['data' => []], $mensagem, billable: false, price: 0.0);
    }
}
