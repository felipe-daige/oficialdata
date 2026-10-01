<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Contracts\FonteSemMovimentacoes;
use App\Services\Consultas\FonteRegistry;
use App\Support\Monitoramento\TribunalCnj;

/**
 * Resolve um número de processo CNJ até a `Fonte` capaz de consultá-lo.
 *
 * O mapa `J.TR => fonte` é montado varrendo o registry atrás de `FonteProcessual` — **não existe
 * lista hardcoded para manter**. Tribunal novo entra registrando a fonte no `AppServiceProvider`,
 * e o monitoramento passa a atendê-lo sem uma linha de código deste lado. É o que mantém a
 * expansão de cobertura (docs/produtos/monitoramento-processos/expansao-tribunais.md) desacoplada.
 *
 * **Cobertura NÃO é nacional.** No CATÁLOGO InfoSimples há 7 de 27 estaduais, 5 de 6 federais e
 * 22 de 24 TRTs, zero superiores (medido em 2026-07-31) — e desses, o que está VENDÁVEL é menos
 * ainda: só o TJSP (1º e 2º grau). Por isso a checagem de cobertura é obrigatória ANTES de
 * vender — cobrar R$ 15/mês por um processo que não se consegue consultar é o pior defeito
 * possível do produto. Quem barra é `motivoNaoCobre()`, em `MonitorarProcessoService::ativar`;
 * `cobre()` é o mesmo veredito em booleano.
 */
class TribunalRouter
{
    public function __construct(
        private FonteRegistry $registry,
    ) {}

    /**
     * Fonte que atende este número de processo, ou null se o tribunal não é coberto.
     *
     * `$grau` desempata entre fontes do mesmo tribunal (no TJSP, 1º e 2º grau são acervos
     * separados). Sem grau explícito, prefere a de 1º — é onde vive o volume.
     */
    public function resolver(?string $numeroCnj, ?int $grau = null): ?FonteProcessual
    {
        $tribunal = Processo::tribunalDoNumero($numeroCnj);

        if ($tribunal === null) {
            return null;
        }

        return $this->fonteDoDestino($tribunal, $grau ?? 1);
    }

    /**
     * A mesma escolha do `resolver()`, endereçada por tribunal+grau em vez de número CNJ.
     *
     * Existe separada porque a tela precisa PRECIFICAR a cobertura antes de haver processo
     * cadastrado: o preço da varredura depende de QUAL fonte atende o destino (robô próprio tem
     * escada por plano, a gêmea paga da InfoSimples não), e sem isto a única forma de descobrir a
     * fonte era inventar um número CNJ do tribunal.
     */
    public function fonteDoDestino(string $tribunal, int $grau): ?FonteProcessual
    {
        $candidatas = $this->fontesDe($tribunal);

        if ($candidatas === []) {
            return null;
        }

        // Fonte VENDÁVEL primeiro. Um tribunal pode ter mais de uma fonte com acervos diferentes
        // e saúde diferente — no TJRJ, a `/processo` está bloqueada na origem (`600`) enquanto o
        // eproc responde `200`. Sem esta preferência, a ordem de registro decidia: o roteador
        // devolvia a bloqueada, a varredura via `pronta() === false` e pausava o processo por
        // "cobertura", com a fonte boa registrada e nunca chamada.
        foreach ([true, false] as $exigirPronta) {
            foreach ($candidatas as $fonte) {
                if ($exigirPronta && $fonte instanceof Fonte && ! $this->vendavel($fonte)) {
                    continue;
                }

                if (in_array($grau, $fonte->grausAtendidos(), true)) {
                    return $fonte;
                }
            }
        }

        // Grau pedido não atendido: devolve a primeira do tribunal em vez de null. Consultar o
        // grau errado ainda é melhor que declarar o tribunal descoberto — e o número CNJ não
        // carrega o grau, então `$grau` é sempre palpite do chamador.
        return $candidatas[0];
    }

    /**
     * O tribunal deste número é coberto E a fonte está vendável agora?
     *
     * **Delega a `motivoNaoCobre()` de propósito** — as duas respondem à mesma pergunta e já
     * chegaram a ter cópias separadas da regra. Quem barra a venda é `motivoNaoCobre()`
     * (`MonitorarProcessoService::ativar`), porque recusar precisa dizer o porquê; `cobre()` é o
     * atalho booleano para quem só precisa do sim/não. Divergir seria liberar cobrança num caso
     * que a tela recusa, ou o contrário.
     */
    public function cobre(?string $numeroCnj, ?int $grau = null): bool
    {
        return $this->motivoNaoCobre($numeroCnj, $grau) === null;
    }

    /** O destino tribunal+grau possui uma fonte vendável agora? */
    public function cobreDestino(string $tribunal, int $grau): bool
    {
        foreach ($this->fontesVendaveis() as $fonte) {
            if (in_array($tribunal, $fonte->tribunaisAtendidos(), true)
                && in_array($grau, $fonte->grausAtendidos(), true)) {
                return true;
            }
        }

        return false;
    }

    /** O destino possui uma fonte vendável que aceita CPF/CNPJ, exigência da vigilância da parte? */
    public function cobreDestinoPorDocumento(string $tribunal, int $grau): bool
    {
        foreach ($this->fontesPorDocumento() as $fonte) {
            if (in_array($tribunal, $fonte->tribunaisAtendidos(), true)
                && in_array($grau, $fonte->grausAtendidos(), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Motivo legível de não cobrir — para a tela dizer a verdade ao usuário em vez de um "não"
     * seco. Null quando cobre.
     */
    public function motivoNaoCobre(?string $numeroCnj, ?int $grau = null): ?string
    {
        if (Processo::tribunalDoNumero($numeroCnj) === null) {
            return 'Número de processo fora do padrão CNJ (20 dígitos).';
        }

        $fonte = $this->resolver($numeroCnj, $grau);

        if ($fonte === null) {
            return 'Ainda não monitoramos este tribunal. Avisamos assim que ele entrar.';
        }

        // Decisão comercial antes do `pronta()`: a origem responde, quem decidiu não vender fomos nós,
        // e a tela não pode culpar o tribunal por isso.
        if ($fonte instanceof Fonte && \App\Services\Advocacia\CatalogoFontesAvulsas::emManutencao($fonte->chave())) {
            return 'Este tribunal está fora de venda enquanto validamos a cobertura da consulta.';
        }

        if ($fonte instanceof Fonte && ! $fonte->pronta()) {
            return 'Este tribunal está temporariamente indisponível na origem.';
        }

        // A fonte acha o processo mas não lê os atos dele (TJPR, 2026-10-01): monitorar seria cobrar
        // por uma trilha que nunca chega. A busca por documento segue valendo.
        if ($fonte instanceof FonteSemMovimentacoes) {
            return 'Neste tribunal conseguimos encontrar o processo, mas ainda não lemos as movimentações. O acompanhamento estará disponível quando a leitura entrar.';
        }

        return null;
    }

    /**
     * Todos os segmentos `J.TR` cobertos e vendáveis agora.
     *
     * @return list<string>
     */
    public function tribunaisCobertos(): array
    {
        return array_column($this->coberturaDetalhada(), 'segmento');
    }

    /**
     * Cobertura pronta para exibição: um item por TRIBUNAL, com as instâncias realmente vendáveis.
     *
     * Agrupa por tribunal e faz a UNIÃO dos graus porque a relação é n:1 — no TJSP são duas fontes
     * (1º e 2º grau, acervos e cobranças separados) para o mesmo segmento `8.26`. A página precisa
     * dos dois eixos: contar tribunais é a promessa geográfica, listar instâncias é o que se
     * consegue de fato consultar.
     *
     * @return list<array{segmento: string, sigla: string, descricao: string, graus: list<int>}>
     */
    public function coberturaDetalhada(): array
    {
        return $this->agruparPorTribunal(array_values(array_filter(
            $this->fontesVendaveis(),
            fn (FonteProcessual $f) => ! $f instanceof FonteSemMovimentacoes,
        )));
    }

    /**
     * Cobertura de quem endereça pela PARTE (CPF/CNPJ), não pelo número do processo.
     *
     * Nem toda fonte processual aceita documento: a unificada da Justiça do Trabalho
     * (`tribunal/trt/processo`) só aceita `grau` + `numero_processo` — mandar `cnpj` para lá devolve
     * `607` **cobrado**, sem processo nenhum. Ela existe no monitoramento porque lá o endereço é o
     * número que o usuário já cadastrou; num produto que parte do documento, ela é oferta falsa.
     *
     * Sem esta lista, `/app/vigilancia` vendia TRT2 a R$ 49/mês para uma varredura que nunca
     * poderia encontrar nada — o pior defeito possível numa feature cujo valor é avisar do processo
     * que o usuário não sabe que existe.
     *
     * @return list<array{segmento: string, sigla: string, descricao: string, graus: list<int>}>
     */
    public function coberturaPorDocumento(): array
    {
        return $this->agruparPorTribunal($this->fontesPorDocumento());
    }

    /**
     * Fontes vendáveis que aceitam busca por CPF/CNPJ.
     *
     * @return list<FonteProcessual>
     */
    public function fontesPorDocumento(): array
    {
        return array_values(array_filter(
            $this->fontesVendaveis(),
            fn (FonteProcessual $f) => $f->aceitaBuscaPorDocumento(),
        ));
    }

    /**
     * @param  list<FonteProcessual>  $fontes
     * @return list<array{segmento: string, sigla: string, descricao: string, graus: list<int>}>
     */
    private function agruparPorTribunal(array $fontes): array
    {
        $porTribunal = [];

        foreach ($fontes as $fonte) {
            foreach ($fonte->tribunaisAtendidos() as $segmento) {
                foreach ($fonte->grausAtendidos() as $grau) {
                    $porTribunal[(string) $segmento][(int) $grau] = true;
                }
            }
        }

        ksort($porTribunal);

        $linhas = [];

        foreach ($porTribunal as $segmento => $graus) {
            $segmento = (string) $segmento;
            $graus = array_map('intval', array_keys($graus));
            sort($graus);

            $linhas[] = [
                'segmento' => $segmento,
                'sigla' => TribunalCnj::sigla($segmento),
                'descricao' => TribunalCnj::descricao($segmento),
                'graus' => $graus,
            ];
        }

        return $linhas;
    }

    /**
     * Fontes processuais vendáveis AGORA — a oferta da busca por documento.
     *
     * Diferente de `tribunaisCobertos()`, que responde "que tribunais atendemos" em segmentos
     * `J.TR`: aqui o que interessa é a CHAMADA, e no mesmo tribunal ela pode ser mais de uma (no
     * TJSP, 1º e 2º grau são acervos separados, dois endpoints, duas cobranças). Quem escolhe
     * onde procurar precisa ver as duas.
     *
     * @return list<FonteProcessual>
     */
    public function fontesVendaveis(): array
    {
        return array_values(array_filter(
            $this->processuais(),
            fn (FonteProcessual $f) => $f instanceof Fonte && $this->vendavel($f),
        ));
    }

    /**
     * Vendável = pronta E fora da manutenção comercial.
     *
     * 🔴 Até 2026-09-11 o roteador olhava só o `pronta()`, e a manutenção comercial
     * (`advocacia.fontes_em_manutencao`) barrava apenas a consulta avulsa. Pôr o PJe em manutenção
     * tirava o card da vitrine e deixava o monitoramento e a vigilância da parte vendendo os mesmos
     * tribunais: a decisão de não vender valia num canal só. A pergunta é a MESMA do catálogo
     * (`CatalogoFontesAvulsas::emManutencao`), não uma cópia.
     *
     * ⚠️ Vale para VENDER, não para varrer: a segunda passada de `fonteDoDestino()` continua
     * devolvendo a fonte do tribunal, então processo já monitorado não fica órfão por decisão
     * comercial tomada depois da compra.
     */
    private function vendavel(Fonte $fonte): bool
    {
        return $fonte->pronta() && ! \App\Services\Advocacia\CatalogoFontesAvulsas::emManutencao($fonte->chave());
    }

    /** @return list<FonteProcessual> */
    private function fontesDe(string $tribunal): array
    {
        $encontradas = [];

        foreach ($this->processuais() as $fonte) {
            if (in_array($tribunal, $fonte->tribunaisAtendidos(), true)) {
                $encontradas[] = $fonte;
            }
        }

        return $encontradas;
    }

    /** @return list<FonteProcessual> */
    private function processuais(): array
    {
        return array_values(array_filter(
            $this->registry->todas(),
            fn (Fonte $f) => $f instanceof FonteProcessual,
        ));
    }
}
