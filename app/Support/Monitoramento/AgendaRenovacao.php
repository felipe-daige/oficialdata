<?php

namespace App\Support\Monitoramento;

use App\Models\Certidao;
use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\FonteRegistry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * QUANDO a renovação automática de uma certidão roda.
 *
 * Regra da spec (docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md):
 * `valida_ate` menos N dias ÚTEIS (3 na instantânea, 8 na assíncrona), às 10h de São Paulo, sem
 * passar de 25% da validade, e nunca no passado. Com apontamento, a cada 30 dias da emissão até
 * regularizar ({@see dataAlvo()}).
 *
 * O calendário é o do `ExpedienteCartorio` (dias úteis + feriados nacionais fixos e móveis): um
 * segundo calendário divergiria do primeiro no primeiro feriado que alguém acrescentasse.
 * Tudo devolve UTC — o Eloquent grava o Carbon como está.
 */
class AgendaRenovacao
{
    /** Teto dos laços de dia útil: config de expediente quebrada não pode travar o executor. */
    private const MAX_DIAS = 60;

    public function __construct(private FonteRegistry $fontes) {}

    public function expediente(): ExpedienteCartorio
    {
        return ExpedienteCartorio::de((array) config('certidoes.renovacao.expediente', []));
    }

    public function antecedenciaDiasUteis(string $chave): int
    {
        $override = config("certidoes.renovacao.antecedencia_por_fonte.{$chave}");
        if (is_numeric($override)) {
            // Negativo = dias úteis DEPOIS de vencer (CRF só oferece novo certificado então).
            return (int) $override;
        }

        $fonte = $this->fontes->get($chave);
        $assincrona = $fonte instanceof FonteDuasEtapas || $fonte instanceof FonteEntregaEmail;

        return max(1, (int) config(
            'certidoes.renovacao.antecedencia_dias_uteis.'.($assincrona ? 'assincrona' : 'instantanea'),
            $assincrona ? 8 : 3,
        ));
    }

    /**
     * Certidão com apontamento: o cliente quer saber quando regulariza, não esperar o vencimento.
     * Pelo RESULTADO (classificador canônico), nunca pela fonte — CNDT positiva, CRF irregular e
     * CND Estadual recusada seguem a mesma regra.
     */
    public function acompanhando(Certidao $c): bool
    {
        return RenovacaoCertidao::temApontamento($c->status);
    }

    public function acompanhamentoDias(): int
    {
        return max(1, (int) config('certidoes.renovacao.acompanhamento_dias', 30));
    }

    /**
     * Data-alvo crua (UTC), SEM o piso de "agora". É o que a guarda "já renovada" compara: com o
     * piso, toda certidão vencendo pareceria agendada para daqui a 1 hora.
     *
     * Com apontamento: emissão + `acompanhamento_dias`, no primeiro dia útil a partir dali — e
     * nunca depois da data que o vencimento daria. A emissão nova empurra a data, então a guarda
     * "já renovada" e o reagendamento do `CertidaoRegistro` valem igual; saindo sem apontamento,
     * a próxima conta já cai na regra do vencimento, sem ninguém trocar nada.
     */
    public function dataAlvo(Certidao $c): ?CarbonImmutable
    {
        $vencimento = $this->dataAlvoPeloVencimento($c);
        if (! $this->acompanhando($c) || $c->emitida_em === null) {
            return $vencimento;
        }

        $exp = $this->expediente();
        $dia = $this->naHora(CarbonImmutable::parse($c->emitida_em->format('Y-m-d'), $exp->timezone()))
            ->addDays($this->acompanhamentoDias());
        for ($i = 0; ! $exp->aberto($dia) && $i < self::MAX_DIAS; $i++) {
            $dia = $dia->addDay();
        }
        $dia = $dia->utc();

        return $vencimento !== null && $vencimento->lt($dia) ? $vencimento : $dia;
    }

    private function dataAlvoPeloVencimento(Certidao $c): ?CarbonImmutable
    {
        if ($c->valida_ate === null) {
            return null;
        }

        $exp = $this->expediente();
        $vence = $this->naHora(CarbonImmutable::parse($c->valida_ate->format('Y-m-d'), $exp->timezone()));

        $alvo = $vence;
        $faltam = $this->antecedenciaDiasUteis((string) $c->tipo);
        if ($faltam <= 0) {
            $restantes = abs($faltam);
            for ($i = 0; ($restantes > 0 || ! $exp->aberto($alvo)) && $i < self::MAX_DIAS; $i++) {
                $alvo = $alvo->addDay();
                if ($exp->aberto($alvo)) {
                    $restantes = max(0, $restantes - 1);
                }
            }

            return $alvo->utc();
        }
        for ($i = 0; $faltam > 0 && $i < self::MAX_DIAS; $i++) {
            $alvo = $alvo->subDay();
            if ($exp->aberto($alvo)) {
                $faltam--;
            }
        }

        return $this->aplicarTeto($c, $alvo, $vence)->utc();
    }

    public function proximaExecucao(Certidao $c, ?CarbonInterface $agora = null): ?CarbonImmutable
    {
        $alvo = $this->dataAlvo($c);
        if ($alvo === null) {
            return null;
        }

        $minimo = CarbonImmutable::instance($agora ?? now())->addHour();

        return $alvo->lt($minimo) ? $this->expediente()->proximaAbertura($minimo) : $alvo;
    }

    /**
     * Acompanhar até EMITIR (a origem não emitiu — INDETERMINADO): sem certidão não há data de
     * emissão nem de validade, então a próxima tentativa conta de agora. Tentar amanhã seria pagar
     * a mesma recusa: quem resolve é o contribuinte, na origem.
     */
    public function proximaTentativaEmissao(?CarbonInterface $agora = null): CarbonImmutable
    {
        $exp = $this->expediente();
        $dia = $this->naHora(CarbonImmutable::instance($agora ?? now())->setTimezone($exp->timezone()))
            ->addDays($this->acompanhamentoDias());
        for ($i = 0; ! $exp->aberto($dia) && $i < self::MAX_DIAS; $i++) {
            $dia = $dia->addDay();
        }

        return $dia->utc();
    }

    /** 10h (SP) do próximo dia útil depois de hoje — rede de segurança do retry. */
    public function proximoDiaUtil(?CarbonInterface $agora = null): CarbonImmutable
    {
        $exp = $this->expediente();
        $dia = $this->naHora(CarbonImmutable::instance($agora ?? now())->setTimezone($exp->timezone()))->addDay();

        for ($i = 0; ! $exp->aberto($dia) && $i < self::MAX_DIAS; $i++) {
            $dia = $dia->addDay();
        }

        return $dia->utc();
    }

    /** Duração de um ciclo, para o painel projetar custo. 30 quando a emissão é desconhecida. */
    public function cicloDias(Certidao $c): int
    {
        if ($c->emitida_em === null || $c->valida_ate === null) {
            return $this->acompanhando($c) ? $this->acompanhamentoDias() : 30;
        }

        return $this->acompanhando($c)
            ? min($this->acompanhamentoDias(), $this->validadeDias($c))
            : $this->validadeDias($c);
    }

    private function validadeDias(Certidao $c): int
    {
        return max(1, (int) abs($c->emitida_em->diffInDays($c->valida_ate)));
    }

    /**
     * Antecedência em dias CORRIDOS nunca passa de `teto_fracao_validade` da validade. Preso no
     * teto, anda para o primeiro dia útil a partir dele; sem dia útil antes do vencimento, recua.
     */
    private function aplicarTeto(Certidao $c, CarbonImmutable $alvo, CarbonImmutable $vence): CarbonImmutable
    {
        if ($c->emitida_em === null) {
            return $alvo;
        }

        $tetoDias = (int) floor($this->validadeDias($c) * (float) config('certidoes.renovacao.teto_fracao_validade', 0.25));
        $piso = $vence->subDays($tetoDias);
        if (! $alvo->lt($piso)) {
            return $alvo;
        }

        $exp = $this->expediente();
        $candidato = $piso;
        for ($i = 0; ! $exp->aberto($candidato) && $candidato->lt($vence) && $i < self::MAX_DIAS; $i++) {
            $candidato = $candidato->addDay();
        }
        if ($candidato->lt($vence) || $exp->aberto($candidato)) {
            return $candidato;
        }

        $candidato = $piso;
        for ($i = 0; ! $exp->aberto($candidato) && $i < self::MAX_DIAS; $i++) {
            $candidato = $candidato->subDay();
        }

        return $candidato;
    }

    private function naHora(CarbonImmutable $dia): CarbonImmutable
    {
        [$h, $m] = array_map('intval', explode(':', (string) config('certidoes.renovacao.hora', '10:00')) + [1 => 0]);

        return $dia->setTime($h, $m);
    }
}
