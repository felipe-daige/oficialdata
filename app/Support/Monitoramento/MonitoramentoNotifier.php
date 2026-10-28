<?php

namespace App\Support\Monitoramento;

use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;

/**
 * Canal de aviso do monitoramento contínuo. Hoje só in-app; mensageria
 * (e-mail/WhatsApp) futura implementa este mesmo contrato.
 */
interface MonitoramentoNotifier
{
    public function assinaturaPausadaSemSaldo(MonitoramentoAssinatura $assinatura): void;

    public function assinaturaPausadaPorFalhas(MonitoramentoAssinatura $assinatura): void;

    /** Freio §6.2 v2: N assinaturas adiadas neste ciclo (nada pausado; retomam no próximo ciclo). */
    public function freioAtuou(\App\Models\User $user, int $assinaturasAdiadas, \Illuminate\Support\Carbon $proximoCiclo, float $consumoCiclo, float $capCiclo): void;

    /** Consumo automático do ciclo atingiu >= 80% do cap. */
    public function consumoProximoDoLimite(\App\Models\User $user, float $consumoCreditos, float $capCreditos): void;

    public function situacaoPiorou(MonitoramentoConsulta $consulta, ?MonitoramentoConsulta $anterior): void;

    public function situacaoMelhorou(MonitoramentoConsulta $consulta, ?MonitoramentoConsulta $anterior): void;

    public function pendenciasSurgiram(MonitoramentoConsulta $consulta): void;

    public function certidaoVencendo(MonitoramentoConsulta $consulta): void;

    /**
     * Uma FONTE mudou de estado entre dois ciclos (ex.: protestos saiu de regular para atenção).
     *
     * Existe porque `situacaoPiorou` só sabe dizer que o resumo do ciclo piorou, e o resumo
     * ignora tudo que não é certidão de regularidade. Com o catálogo à la carte aberto, é este
     * aviso que nomeia o que aconteceu — "Protestos" é acionável, "situação piorou" não é.
     *
     * @param  array{chave: string, titulo: string, de: string, para: string, piorou: bool}  $mudanca
     */
    public function fonteMudou(MonitoramentoConsulta $consulta, array $mudanca): void;

    /**
     * A CONTAGEM de uma fonte sem veredito de regularidade mudou entre dois ciclos (ex.:
     * participações societárias de 3 para 5).
     *
     * Sem direção de propósito: `$mudanca` não traz `piorou`, e o canal não pode inferir cor de
     * a contagem ter subido ou descido — achar nem sempre é má notícia, e não achar nem sempre é
     * boa. Quem decide o que a mudança significa é quem lê.
     *
     * @param  array{chave: string, titulo: string, de: int, para: int}  $mudanca
     */
    public function contagemMudou(MonitoramentoConsulta $consulta, array $mudanca): void;
}
