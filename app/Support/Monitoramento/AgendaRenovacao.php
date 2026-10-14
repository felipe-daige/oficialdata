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
 * passar de 25% da validade, e nunca no passado.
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
            return max(1, (int) $override);
        }

        $fonte = $this->fontes->get($chave);
        $assincrona = $fonte instanceof FonteDuasEtapas || $fonte instanceof FonteEntregaEmail;

        return max(1, (int) config(
            'certidoes.renovacao.antecedencia_dias_uteis.'.($assincrona ? 'assincrona' : 'instantanea'),
            $assincrona ? 8 : 3,
        ));
    }

    /**
     * Data-alvo crua (UTC), SEM o piso de "agora". É o que a guarda "já renovada" compara: com o
     * piso, toda certidão vencendo pareceria agendada para daqui a 1 hora.
     */
    public function dataAlvo(Certidao $c): ?CarbonImmutable
    {
        if ($c->valida_ate === null) {
            return null;
        }

        $exp = $this->expediente();
        $vence = $this->naHora(CarbonImmutable::parse($c->valida_ate->format('Y-m-d'), $exp->timezone()));

        $alvo = $vence;
        $faltam = $this->antecedenciaDiasUteis((string) $c->tipo);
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
            return 30;
        }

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

        $tetoDias = (int) floor($this->cicloDias($c) * (float) config('certidoes.renovacao.teto_fracao_validade', 0.25));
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
