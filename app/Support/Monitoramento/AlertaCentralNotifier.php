<?php

namespace App\Support\Monitoramento;

use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\User;
use App\Services\AlertaCentralService;
use App\Support\Dinheiro;
use Illuminate\Support\Carbon;

class AlertaCentralNotifier implements MonitoramentoNotifier
{
    public function __construct(
        private AlertaCentralService $alertas,
    ) {}

    public function assinaturaPausadaSemSaldo(MonitoramentoAssinatura $assinatura): void
    {
        $nome = $this->nomeAlvo($assinatura);

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $assinatura->user_id,
            'tipo' => 'monitoramento_pausado_saldo',
            'severidade' => 'alta',
            'titulo' => 'Monitoramento pausado por saldo insuficiente',
            'descricao' => "O monitoramento contínuo de {$nome} foi pausado porque não havia saldo suficiente para o ciclo. Adicione saldo e reative a assinatura.",
            'participante_id' => $assinatura->participante_id,
            'cliente_id' => $assinatura->cliente_id,
        ]);
    }

    public function assinaturaPausadaPorFalhas(MonitoramentoAssinatura $assinatura): void
    {
        $nome = $this->nomeAlvo($assinatura);

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $assinatura->user_id,
            'tipo' => 'monitoramento_pausado_falhas',
            'severidade' => 'alta',
            'titulo' => 'Monitoramento pausado após falhas seguidas',
            'descricao' => "O monitoramento contínuo de {$nome} foi pausado após 3 tentativas seguidas de consulta sem sucesso. Reative a assinatura para tentar novamente.",
            'participante_id' => $assinatura->participante_id,
            'cliente_id' => $assinatura->cliente_id,
        ]);
    }

    public function freioAtuou(User $user, int $assinaturasAdiadas, Carbon $proximoCiclo): void
    {
        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $user->id,
            'tipo' => 'monitoramento_freio_atuou',
            'severidade' => 'media',
            'titulo' => 'Freio de consumo atuou no monitoramento automático',
            'descricao' => "{$assinaturasAdiadas} assinatura(s) de monitoramento aguardando o próximo ciclo (a partir de {$proximoCiclo->format('d/m/Y')}): o consumo automático atingiu o limite definido. Nada foi pausado — as consultas retomam sozinhas. Aumente o limite no painel de monitoramento se quiser antecipar.",
        ]);
    }

    public function consumoProximoDoLimite(User $user, float $consumoCreditos, float $capCreditos): void
    {
        $consumoBrl = Dinheiro::brl($consumoCreditos);
        $capBrl = Dinheiro::brl($capCreditos);

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $user->id,
            'tipo' => 'monitoramento_consumo_80',
            'severidade' => 'media',
            'titulo' => 'Monitoramento automático chegou a 80% do limite do ciclo',
            'descricao' => "O monitoramento automático já consumiu {$consumoBrl} de {$capBrl} neste ciclo. Ao atingir o limite, as próximas consultas aguardam o próximo ciclo.",
        ]);
    }

    public function cicloAdiadoPorLimite(User $user, int $assinaturasAdiadas, float $consumoCiclo, float $capCiclo): void
    {
        $consumoBrl = Dinheiro::brl($consumoCiclo);
        $capBrl = Dinheiro::brl($capCiclo);

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $user->id,
            'tipo' => 'monitoramento_ciclo_adiado',
            'severidade' => 'media',
            'titulo' => 'Monitoramento automático: consultas adiadas para o próximo ciclo',
            'descricao' => "O monitoramento automático já consumiu {$consumoBrl} do limite de {$capBrl} deste ciclo. Para não passar do limite, {$assinaturasAdiadas} assinatura(s) ficou(ram) para o próximo ciclo, sem cobrança. Nada foi cancelado: a verificação é retomada sozinha quando o ciclo virar, ou assim que o limite for aumentado.",
        ]);
    }

    public function situacaoPiorou(MonitoramentoConsulta $consulta, ?MonitoramentoConsulta $anterior): void
    {
        $de = $anterior?->situacao_geral ?? 'desconhecida';

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $consulta->user_id,
            'tipo' => 'monitoramento_situacao_piorou',
            'severidade' => 'alta',
            'titulo' => 'Situação do CNPJ piorou',
            'descricao' => "A situação geral mudou de {$de} para {$consulta->situacao_geral} na última consulta do monitoramento contínuo.",
            'participante_id' => $consulta->participante_id,
            'cliente_id' => $consulta->cliente_id,
            'monitoramento_consulta_id' => $consulta->id,
        ]);
    }

    public function situacaoMelhorou(MonitoramentoConsulta $consulta, ?MonitoramentoConsulta $anterior): void
    {
        $de = $anterior?->situacao_geral ?? 'desconhecida';

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $consulta->user_id,
            'tipo' => 'monitoramento_situacao_melhorou',
            'severidade' => 'baixa',
            'titulo' => 'Situação do CNPJ melhorou',
            'descricao' => "A situação geral mudou de {$de} para {$consulta->situacao_geral} na última consulta do monitoramento contínuo.",
            'participante_id' => $consulta->participante_id,
            'cliente_id' => $consulta->cliente_id,
            'monitoramento_consulta_id' => $consulta->id,
        ]);
    }

    public function pendenciasSurgiram(MonitoramentoConsulta $consulta): void
    {
        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $consulta->user_id,
            'tipo' => 'monitoramento_pendencias_surgiram',
            'severidade' => 'media',
            'titulo' => 'Surgiram pendências no CNPJ',
            'descricao' => 'A última consulta do monitoramento contínuo detectou pendências que não existiam na consulta anterior.',
            'participante_id' => $consulta->participante_id,
            'cliente_id' => $consulta->cliente_id,
            'monitoramento_consulta_id' => $consulta->id,
        ]);
    }

    public function certidaoVencendo(MonitoramentoConsulta $consulta): void
    {
        $validade = optional($consulta->proxima_validade)->format('d/m/Y');

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $consulta->user_id,
            'tipo' => 'monitoramento_certidao_vencendo',
            'severidade' => 'media',
            'titulo' => 'Certidão vencendo',
            // Sem "(dentro de 30 dias)": a janela deste aviso é fixa de propósito (ver
            // AvaliarMudancaSituacao::JANELA_VALIDADE_DIAS), mas desde que o vencimento de
            // certidão virou preferência do usuário a frase contradizia quem escolheu outra
            // escada em /app/perfil/configuracoes — recebia 30 dias antes um e-mail dizendo 30.
            'descricao' => "Uma certidão do CNPJ monitorado vence em {$validade}.",
            'participante_id' => $consulta->participante_id,
            'cliente_id' => $consulta->cliente_id,
            'monitoramento_consulta_id' => $consulta->id,
        ]);
    }

    public function fonteMudou(MonitoramentoConsulta $consulta, array $mudanca): void
    {
        $titulo = (string) ($mudanca['titulo'] ?? $mudanca['chave'] ?? 'Consulta');
        $piorou = (bool) ($mudanca['piorou'] ?? false);
        $de = self::BUCKET_LABEL[$mudanca['de'] ?? ''] ?? (string) ($mudanca['de'] ?? '');
        $para = self::BUCKET_LABEL[$mudanca['para'] ?? ''] ?? (string) ($mudanca['para'] ?? '');

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $consulta->user_id,
            // Tipo distinto por direção: o painel de alertas filtra por severidade, e uma
            // melhora listada junto das pioras faz o usuário parar de ler a lista.
            'tipo' => $piorou ? 'monitoramento_fonte_piorou' : 'monitoramento_fonte_melhorou',
            'severidade' => $piorou ? 'alta' : 'baixa',
            // O título NOMEIA a fonte: é ele que aparece na lista do painel, e "Situação do CNPJ
            // piorou" repetido 8 vezes não diz onde clicar.
            'titulo' => $titulo.($piorou ? ': mudou para '.$para : ': voltou para '.$para),
            'descricao' => "{$titulo} saiu de \"{$de}\" para \"{$para}\" na última consulta do monitoramento contínuo.",
            'participante_id' => $consulta->participante_id,
            'cliente_id' => $consulta->cliente_id,
            'monitoramento_consulta_id' => $consulta->id,
        ]);
    }

    /** Bucket do badge em palavra de usuário — ninguém fora do código lê "atencao". */
    private const BUCKET_LABEL = [
        'regular' => 'regular',
        'atencao' => 'com pendência',
        'indeterminado' => 'sem emissão',
    ];

    private function nomeAlvo(MonitoramentoAssinatura $assinatura): string
    {
        $alvo = $assinatura->alvo();

        return $alvo?->razao_social ?? 'CNPJ monitorado';
    }
}
