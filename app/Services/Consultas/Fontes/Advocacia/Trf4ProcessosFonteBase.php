<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Providers\Trf4ConsultaProvider;
use App\Support\Egresso\Egresso;

/**
 * Justiça Federal da 4ª Região (PR, RS, SC) pela Consulta Processual Unificada do TRF4.
 *
 * Herda do e-SAJ pelo mesmo motivo do eproc: o CONTRATO `data[0].processos[]` é o mesmo, então
 * persistência, roteador e relatório funcionam sem mudança. O que muda é o provider
 * (`Trf4ConsultaProvider`) e o gate. Spec: docs/provedores/trf4/consulta.md.
 */
abstract class Trf4ProcessosFonteBase extends EsajProcessosFonteBase
{
    public function provider(): string
    {
        return 'trf4_consulta';
    }

    public function slug(): string
    {
        return 'trf4/'.$this->caderno();
    }

    protected function tribunal(): string
    {
        return 'trf4';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Paraná, Rio Grande do Sul e Santa Catarina';
    }

    public function siglaCurta(): string
    {
        return 'TRF4';
    }

    public function tribunaisAtendidos(): array
    {
        return ['4.04'];
    }

    public function params(array $alvo): array
    {
        $nome = trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''));

        return parent::params($alvo) + ($nome !== '' ? ['alvo_nome' => $nome] : []);
    }

    /** Um Turnstile por busca. No 1º grau por documento são três (PR, RS e SC). */
    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.trf4_consulta.custo_captcha', 0.01);
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.trf4_consulta.habilitado', false)
            && Egresso::pronto(Trf4ConsultaProvider::PONTO_EGRESSO)
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /**
     * O corte é NOSSO, não da origem: a relação vem inteira (Caixa no RS: 8.391 numa página) e o
     * provider guarda os primeiros `max_processos`. Declarado aqui para o card sair "2000+" e a
     * venda de páginas não oferecer continuação que não existe.
     */
    public function tetoDaRelacao(): ?int
    {
        return max(1, (int) config('consultas.providers.trf4_consulta.max_processos', 2000));
    }

    /**
     * O aviso que a relação precisa carregar: no PR e em SC a busca por CPF/CNPJ do portal só
     * alcança processos ANTIGOS (medido 2026-10-01); os do eproc dessas seções aparecem por número.
     * Sem isto, "nenhum processo no PR" leria como "nada consta".
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $bloco = parent::normalizar($raw, $status);

        if ($this->caderno() !== 'primeiro-grau' || ! in_array($status, ['sucesso', 'nao_encontrado'], true) || ! isset($bloco[$this->chave()])) {
            return $bloco;
        }

        $antigos = (int) ($raw['data'][0]['processos_numeracao_antiga'] ?? 0);
        $aviso = 'No Paraná e em Santa Catarina, a busca por CPF/CNPJ do TRF4 só alcança processos antigos; os do eproc dessas seções são encontrados pelo número do processo.';

        if ($antigos > 0) {
            $aviso .= sprintf(' %d processo(s) com numeração antiga foram listados pelo tribunal e não entram no acervo.', $antigos);
        }

        $atual = trim((string) ($bloco[$this->chave()]['mensagem'] ?? ''));
        $bloco[$this->chave()]['mensagem'] = trim($atual.' '.$aviso);
        if (($raw['data'][0]['forma_consulta'] ?? null) === 'documento') {
            // Mesmo sem ocorrências, a descoberta não alcançou o eproc de PR/SC.
            $bloco[$this->chave()]['relacao_parcial'] = true;
        }

        return $bloco;
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['ficha_url', 'sistema_origem', 'competencia']);
    }
}
