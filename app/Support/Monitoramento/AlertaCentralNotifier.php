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

    public function freioAtuou(User $user, int $assinaturasAdiadas, Carbon $proximoCiclo, float $consumoCiclo, float $capCiclo): void
    {
        $consumoBrl = Dinheiro::brl($consumoCiclo);
        $capBrl = Dinheiro::brl($capCiclo);

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $user->id,
            'tipo' => 'monitoramento_freio_atuou',
            'severidade' => 'media',
            'titulo' => 'Freio de consumo atuou no monitoramento automático',
            'descricao' => "{$assinaturasAdiadas} assinatura(s) de monitoramento aguardando o próximo ciclo (a partir de {$proximoCiclo->format('d/m/Y')}): o consumo automático atingiu o limite definido, {$consumoBrl} de {$capBrl} neste ciclo. Nada foi pausado — as consultas retomam sozinhas. Aumente o limite no painel de monitoramento se quiser antecipar.",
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
            // Sem isto, duas fontes na mesma direcao no mesmo ciclo davam o mesmo hash (tipo +
            // alvo + consulta) e a segunda sobrescrevia a primeira em silencio.
            'dedup_extra' => 'fonte:'.($mudanca['chave'] ?? ''),
        ]);
    }

    public function contagemMudou(MonitoramentoConsulta $consulta, array $mudanca): void
    {
        $titulo = (string) ($mudanca['titulo'] ?? $mudanca['chave'] ?? 'Consulta');
        $de = (int) ($mudanca['de'] ?? 0);
        $para = (int) ($mudanca['para'] ?? 0);
        $subiu = $para > $de;

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $consulta->user_id,
            // Um tipo só e severidade fixa: contagem não é veredito, então a direção não vira
            // cor nem urgência (verde sobre "1 óbito registrado" foi o bug do lote 401). O verbo
            // do título diz o que aconteceu; o significado é de quem lê.
            'tipo' => 'monitoramento_contagem_mudou',
            'severidade' => 'media',
            'titulo' => "{$titulo}: total ".($subiu ? 'subiu' : 'caiu')." de {$de} para {$para}",
            // "registros" é o teto do que a fonte afirma: não é "empresas do alvo" nem "marcas
            // do titular" — a fonte achou associações, não provou titularidade.
            'descricao' => "{$titulo} passou de {$de} ".($de === 1 ? 'registro' : 'registros')
                ." para {$para} ".($para === 1 ? 'registro' : 'registros')
                .' na última consulta do monitoramento contínuo. Abra a consulta para ver o que mudou.',
            'participante_id' => $consulta->participante_id,
            'cliente_id' => $consulta->cliente_id,
            'monitoramento_consulta_id' => $consulta->id,
            // Várias fontes de contagem podem mudar no mesmo ciclo; sem isto o hash (tipo +
            // alvo + consulta) colidia e a segunda sobrescrevia a primeira.
            'dedup_extra' => 'contagem:'.($mudanca['chave'] ?? ''),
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
