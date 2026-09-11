<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteAutoDescrita;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\Concerns\ProcessosDeRelacaoSimples;
use App\Support\DataBr;

/**
 * Base das consultas PROCESSUAIS sobre o PJe, dirigidas pelo container de RPA.
 *
 * Contrato e medições: `docs/plataforma/rpa/pje-consulta-publica.md`.
 *
 * ## Irmã do e-SAJ, com UMA diferença que decide tudo
 *
 * `EsajProcessosFonteBase` lê HTML pronto por `curl` do próprio `app-1`. Esta família **não pode**:
 * o botão de busca do PJe faz `A4J.AJAX.Submit` SEM `reRender`, o RichFaces devolve só o painel de
 * mensagens e a tabela nunca chega. Por isso `provider()` é `pje` (container), não uma leitura
 * direta. Tudo o mais — contrato de saída, `ProcessosDeRelacaoSimples`, `TribunalRouter` — é igual.
 *
 * ## O que ela ABRE
 *
 * Busca por **CPF/CNPJ da parte** e por **número CNJ**, com a ficha completa: partes dos dois polos
 * com advogados e OAB, movimentos com data e hora, documentos com tipo. Medido em 2026-09-02 no
 * TJMG: 30 processos para o CNPJ da Telefônica, ficha com 3 no polo ativo, **23 no polo passivo**
 * (três páginas do Datascroller, percorridas) e 15 movimentos.
 *
 * ⚠️ **Cobertura é por TRIBUNAL, e o smoke é por tribunal.** "O campo existe no HTML" não é smoke —
 * foi o erro que fez a contagem inicial dizer 8 portais aptos, dos 8 que tinham a tela.
 *
 * 🔴 **CORRIGIDO em 2026-09-08.** Este bloco dizia que "TJBA, TRF1 e TRF6 têm reCAPTCHA LIGADO" e
 * que "só DOIS passaram na busca real" — e a auditoria do lote 570 mostrou que isso já era falso
 * quando foi escrito. O captcha do PJe vem SEMPRE embutido e quem decide é o `if`; em todos os
 * portais medidos ele está DESLIGADO. O que houve foi um defeito do NOSSO guard: ele comparava o
 * literal `if (false) { grecaptcha` e esses três usam a família `hcaptcha`, então três tribunais
 * gratuitos foram reprovados com `CAPTCHA_VISIVEL` e anotados aqui como se a origem os tivesse
 * fechado. O guard passou a comparar por regex e aceita as três famílias
 * (`src/pje/consulta.js::conferirCaptcha` no `oficialdata-rpa-1`). Fora de verdade seguem só TJRR
 * e TRF5, numa versão de PJe sem `executarReCaptcha()`.
 *
 * Quem entrega hoje, cada um com smoke próprio na classe: TJMG, TJMA, TJPE, TRF1 e TRF6.
 *
 * ⚠️ **A ausência de comprovante da ORIGEM é o limite conhecido desta família** (daí
 * `FonteSemComprovanteDaOrigem`): diferente do e-SAJ, que arquiva a página do tribunal com URL,
 * params e sha256, aqui o "nada consta" sai num PDF sintético NOSSO. As guardas do container
 * (captcha conferido a cada consulta, documento relido no campo antes de submeter, página de
 * manutenção reconhecida) existem porque, sem a página arquivada, uma leitura que falhou em
 * silêncio seria indistinguível de um acervo vazio.
 */
abstract class PjeProcessosFonteBase implements Fonte, FonteAutoDescrita, FonteProcessual, FonteSemComprovanteDaOrigem
{
    use ProcessosDeRelacaoSimples {
        dadosProcessoDe as private dadosProcessoDeRelacaoSimples;
    }

    /**
     * Quantos processos a tela pública do PJe exibe numa busca por documento — e a partir de quando
     * o número deixa de ser contagem.
     *
     * 🔴 **Oito medições, oito vezes 30.** INSS no TRF1 e Itaú no TJMG (2026-09-11), e os smokes
     * registrados nas 5 subclasses: Telefônica no TJMG, TRF1 e TRF6, Bradesco no TJMA, Banco do
     * Brasil e Telefônica no TJPE. O INSS é o réu mais processado da Justiça Federal: "30" ali não é
     * acervo, é o que a tela mostra. O total vem do texto `N resultados encontrados` da própria
     * página (`seletores.json` → `regexTotal`), e o robô não percorre a relação além dela.
     *
     * ⚠️ **Em aberto:** se o portal limita a busca em 30 ou pagina de 30 em 30. A mensagem foi escrita
     * para ser verdadeira nos dois casos. Parte com exatamente 30 processos também cai aqui — e recebe
     * um "pode ter outros", que custa pouco perto de afirmar completude a quem tem mil.
     */
    private const LIMITE_DA_TELA = 30;

    /** Chave do tribunal em `config.pje.portais` do container (ex.: `tjmg`). */
    abstract protected function tribunal(): string;

    /** Estado por extenso COM a preposição (`de Minas Gerais`, `do Maranhão`). Ver a base do e-SAJ. */
    abstract protected function estadoPorExtenso(): string;

    public function provider(): string
    {
        return 'pje';
    }

    public function slug(): string
    {
        return 'pje/'.$this->tribunal();
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /** Pesquisa de acervo, não emissão de documento — o grupo que carrega o chip "Não é certidão". */
    public function grupoDaVitrine(): string
    {
        return 'processual';
    }

    /** `TJMG-PJE`. O sufixo separa do acervo pago do mesmo tribunal, que é OUTRO sistema. */
    public function siglaCurta(): string
    {
        return strtoupper($this->tribunal()).'-PJE';
    }

    public function origemPorExtenso(): string
    {
        return 'O Tribunal '.$this->estadoPorExtenso().' ('.strtoupper($this->tribunal()).' — acervo PJe)';
    }

    public function fornece(): array
    {
        // 🔴 CORRIGIDO em 2026-09-03. Era `['processos']` — literal, IGUAL em toda subclasse
        // (TjmgPjeProcessosFonte, TjmaPjeProcessosFonte, TjpePjeProcessosFonte, Trf1/Trf6...).
        // `FonteRegistry::porAtributo` é `chave => Fonte` SEM checar colisão: cada fonte registrada
        // pisava na anterior no mesmo slot 'processos', e só a ÚLTIMA (`DataJudHistoricoFonte`,
        // que também usa 'processos') sobrevivia. `fontesDe(['processos'])` nunca devolvia nenhuma
        // fonte PJe por tribunal — mesmo pedida por `somenteFontes` explícito, porque a
        // interseção parte de uma lista que já não a contém. Foi o bug do lote #523
        // (`handoff-tjmg-pje-nao-executa.md`): fechou `concluido` em 1s, resultado ficou
        // `pendente` para sempre, sem log, sem pendência — a fila de fontes estava VAZIA.
        //
        // `EsajProcessosFonteBase` e `PjeConsultaApiProcessosFonteBase` (mesma forma: 1 classe
        // base, N fontes por tribunal) já faziam certo com `$this->chave()`. Esta base era a
        // única fora do padrão.
        return [$this->chave()];
    }

    public function params(array $alvo): array
    {
        return array_filter([
            'processo' => preg_replace('/\D/', '', (string) ($alvo['processo'] ?? '')),
            'documento' => preg_replace('/\D/', '', (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '')),
        ], fn ($v) => $v !== '' && $v !== null);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** Origem pública e gratuita, captcha desligado nos tribunais configurados: não há fatura. */
    public function custoCreditos(): float
    {
        return 0.0;
    }

    /**
     * Pronta apenas quando o tribunal está liberado E a fonte foi publicada.
     *
     * ⚠️ A lista de portais vive no CONTAINER (`config.pje.portais`), não aqui — mantê-la nos dois
     * lados faria as duas divergirem, e divergir aqui é vender monitoramento de tribunal que nunca
     * é consultado. O que esta trava confere é a decisão de PRODUTO (liberada ou não).
     */
    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $p = $this->params($alvo);

        return ($p['processo'] ?? '') !== '' || ($p['documento'] ?? '') !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta processual precisa do número do processo ou do CPF/CNPJ da parte.';
    }

    public function aceitaNumeroProcesso(): bool
    {
        return true;
    }

    /** Indexa por documento da parte — é o que sustenta a vigilância de partes. */
    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }

    public function chaveParamProcesso(): string
    {
        return 'processo';
    }

    public function chaveNumeroNoRegistro(): string
    {
        return 'numero_processo';
    }

    protected function chavesLista(): array
    {
        return ['processos'];
    }

    protected function chavesExtras(): array
    {
        return [
            'classe', 'assunto', 'orgao_julgador', 'jurisdicao', 'data_distribuicao',
            // 🔴 Os polos viajam como LINHAS DE TEXTO, não objetos. É o que a tela publica: nome,
            // documento mascarado e papel na mesma string. Quebrar em campos exigiria um parser de
            // nome de parte, que erra em nome composto e em razão social com vírgula — e um campo
            // errado é pior que a linha crua, que é exatamente o que o tribunal publicou.
            'polo_ativo', 'polo_passivo',
            'documentos', 'url',
            // 🔴 Quantos o tribunal DIZ que existem vs. quantos vieram. Sem isto, uma trilha
            // decepada pela janela de 15 fica idêntica a uma completa no banco.
            'janela',
            // Ficha que falhou preserva o motivo: sem isto ela pareceria processo sem movimentação.
            'erro',
        ];
    }

    /**
     * Movimentos do PJe → o shape `data`/`texto` que a persistência deduplica.
     *
     * A origem entrega `05/06/2026 14:04:41 - Juntada de Petição de procuração` numa string só.
     * A data sai do prefixo; o resto é o texto. Linha sem data reconhecível é descartada em vez de
     * gravada com data de hoje — data errada num monitoramento vira alerta falso.
     */
    public function movimentacoesDe(array $registro): array
    {
        $linhas = $registro['movimentacoes'] ?? [];

        if (! is_array($linhas)) {
            return [];
        }

        $saida = [];
        foreach ($linhas as $linha) {
            if (! is_string($linha)) {
                continue;
            }

            if (! preg_match('/^(\d{2}\/\d{2}\/\d{4})(?:\s+\d{2}:\d{2}:\d{2})?\s*-\s*(.+)$/u', trim($linha), $m)) {
                continue;
            }

            $data = DataBr::parse($m[1]);
            $texto = trim($m[2]);

            if ($data === null || $texto === '') {
                continue;
            }

            $saida[] = ['data' => $data->toDateString(), 'texto' => $texto];
        }

        return $saida;
    }

    /**
     * Registro cru → bloco do resultado. Espelha a base do e-SAJ, com os campos que o PJe tem.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status' => 'Negativa',
                'nada_consta' => true,
                'total_registros' => 0,
                'registros' => [],
                // Descritivo de propósito: não constar NESTE acervo não afirma ausência de processo
                // no tribunal — o PJe é o sistema eletrônico, e o acervo clássico é outro.
                'mensagem' => 'Nenhum processo localizado no acervo eletrônico (PJe) deste tribunal.',
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        if ($status !== 'sucesso') {
            // retry/fatal ficam na trilha `_fontes_erro` do job, como nas demais processuais.
            return [];
        }

        $data = $raw['data'][0] ?? [];
        $processos = is_array($data['processos'] ?? null) ? $data['processos'] : [];
        $total = (int) ($data['total_encontrado'] ?? count($processos));
        $truncadas = (int) ($data['fichas_truncadas'] ?? 0);
        $limitada = $total >= self::LIMITE_DA_TELA;

        return $this->bloco([
            'status' => $processos === [] ? 'Negativa' : 'Positiva',
            'nada_consta' => $processos === [],
            'total_registros' => $total,
            'registros' => array_map(fn (array $r) => $this->linha($r), $processos),
            'fichas_truncadas' => $truncadas,
            // 🔴 Declara que a relação bateu no que a tela exibe, para quem lê o bloco (kit de
            // conferência, canário) não precisar reinferir do número. NÃO é `tem_mais_paginas`:
            // aquele acende "o tribunal indicou mais páginas; continuar é consulta cobrada", e nem o
            // tribunal indicou nada nem existe continuação para o PJe.
            'relacao_limitada' => $limitada,
            'mensagem' => $this->mensagem($total, count($processos), $truncadas, $limitada),
        ]);
    }

    /**
     * Uma linha do comprovante.
     *
     * @param  array<string, mixed>  $registro
     * @return array<string, string>
     */
    private function linha(array $registro): array
    {
        $movimentacoes = $this->movimentacoesDe($registro);
        $ultima = $movimentacoes[0] ?? null;

        return array_filter([
            'processo' => (string) ($registro['numero_processo'] ?? ''),
            'classe' => (string) ($registro['classe'] ?? ''),
            'assunto' => (string) ($registro['assunto'] ?? ''),
            'orgao_julgador' => (string) ($registro['orgao_julgador'] ?? ''),
            'jurisdicao' => (string) ($registro['jurisdicao'] ?? ''),
            'distribuicao' => (string) ($registro['data_distribuicao'] ?? ''),
            // Os polos são LINHAS de texto; no comprovante entram contados, não despejados — a
            // ficha medida tinha 23 participantes no polo passivo, e isso não cabe numa célula.
            'partes' => sprintf(
                '%d no polo ativo, %d no passivo',
                count((array) ($registro['polo_ativo'] ?? [])),
                count((array) ($registro['polo_passivo'] ?? [])),
            ),
            'ultima_movimentacao' => $ultima === null
                ? ''
                : $ultima['data'].' — '.mb_strimwidth($ultima['texto'], 0, 180, '…'),
            /*
             * 🔴 "15 de 43", não "15". A consulta pública do PJe corta os movimentos em 15 e não
             * dá caminho para o resto; imprimir só o que veio afirmaria ao cliente que o processo
             * tem 15 movimentações quando ele tem 43. O número cheio é do TRIBUNAL — repetir a
             * consulta não traz os que faltam, porque a origem não os oferece sem login.
             */
            'total_movimentacoes' => $this->totalMovimentacoes($registro, count($movimentacoes)),
        ], fn (string $v) => $v !== '');
    }

    /**
     * `15` quando a trilha veio inteira, `15 de 43` quando a origem cortou.
     *
     * @param  array<string, mixed>  $registro
     */
    private function totalMovimentacoes(array $registro, int $capturados): string
    {
        $janela = $registro['janela']['movimentos'] ?? null;
        $declarados = is_array($janela) ? ($janela['declarados'] ?? null) : null;

        return is_int($declarados) && $declarados > $capturados
            ? sprintf('%d de %d', $capturados, $declarados)
            : (string) $capturados;
    }

    /**
     * Frase que NÃO afirma um total que não temos.
     *
     * 🔴 Dizia "30 processo(s) localizado(s) na origem" para o INSS no TRF1 (2026-09-11) — frase de
     * contagem exata sobre o número que a tela exibe. Com a relação no limite, o número passa a ser
     * apresentado como o que ele é. Abaixo do limite nada muda: ali "na origem" é verdade, e o
     * truncamento é o NOSSO teto de fichas abertas, não parte faltando.
     */
    private function mensagem(int $total, int $nesta, int $truncadas, bool $limitada): string
    {
        if ($total === 0) {
            return 'Nenhum processo localizado no acervo eletrônico (PJe) deste tribunal.';
        }

        if ($limitada) {
            $frase = sprintf(
                'A consulta pública do PJe exibiu %d processos para este documento. Esse número é o que a tela pública mostra, não o total do acervo: a parte pode ter outros processos neste tribunal.',
                $total,
            );

            if ($nesta < $total) {
                $frase .= sprintf(' %d detalhado(s) nesta consulta', $nesta)
                    .($truncadas > 0 ? sprintf('; %d ficha(s) não foram abertas nesta passagem.', $truncadas) : '.');
            }

            return $frase;
        }

        $frase = $total === $nesta
            ? sprintf('%d processo(s) localizado(s).', $total)
            : sprintf('%d processo(s) localizado(s) na origem; %d detalhado(s) nesta consulta.', $total, $nesta);

        return $truncadas > 0
            ? $frase.sprintf(' %d ficha(s) não foram abertas nesta passagem.', $truncadas)
            : $frase;
    }

    /**
     * O PJe não emite documento — responde uma tela. O comprovante é nosso, com estas colunas.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'processo' => 'Processo',
            'classe' => 'Classe',
            'assunto' => 'Assunto',
            'orgao_julgador' => 'Órgão julgador',
            'jurisdicao' => 'Jurisdição',
            'distribuicao' => 'Distribuição',
            'partes' => 'Partes',
            'ultima_movimentacao' => 'Última movimentação',
            'total_movimentacoes' => 'Movimentações',
        ];
    }

    /** @param array<string, mixed> $dados @return array<string, mixed> */
    protected function bloco(array $dados): array
    {
        return [
            $this->chave() => $dados,
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
