<?php

namespace App\Console\Commands;

use App\Models\MonitoramentoAssinatura;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Monitoramento\FranquiaPartes;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Support\Documento;
use Illuminate\Console\Command;

/**
 * Migra uma assinatura de monitoramento VIVA para o produto certo, depois que o gate passou a
 * barrar a criação de assinatura nessas fontes (`tem_vigilancia` e `repasse`).
 *
 * O gate guarda só a CRIAÇÃO, de propósito: reavaliá-lo no ciclo derrubaria a seleção para vazia,
 * o ciclo cairia em `marcarErro` e a terceira falha pausaria a assinatura sozinha, em silêncio.
 * Este comando é o caminho honesto: leva o contratado para onde ele funciona, ou encerra dizendo
 * por quê.
 *
 * Sem `--enviar` é SECO: imprime o que faria e não toca em nada, porque o alvo é cliente real e
 * olhar não pode ser o mesmo gesto que agir (mesmo padrão de `vigilancia:orientar`).
 *
 * - `tem_vigilancia`: cria a Vigilância pelo serviço (`VigilanciaPartes::assinar`, que aplica
 *   franquia e cadência), com tribunal × grau lidos da própria fonte (código CNJ, nunca sigla).
 * - `repasse`: não há Vigilância; a fonte sai da assinatura e a consulta passa a ser sob demanda.
 * - Seleção mista: só a fonte barrada sai; a assinatura segue ativa com o resto, mais barata.
 * - Fonte única: a assinatura é encerrada (`cancelar`). `monitoramento_consultas` nunca é apagado.
 */
class MigrarAssinaturaParaVigilanciaCommand extends Command
{
    protected $signature = 'monitoramento:migrar-para-vigilancia
        {assinatura : id da assinatura de monitoramento}
        {--enviar : executa de verdade; sem isto apenas imprime}';

    protected $description = 'Migra fonte barrada pelo gate (tem_vigilancia/repasse) de uma assinatura viva para a Vigilância';

    public function handle(CatalogoFontesAvulsas $catalogo, VigilanciaPartes $vigilancia, FranquiaPartes $franquia): int
    {
        $a = MonitoramentoAssinatura::with(['user', 'cliente', 'participante'])->find((int) $this->argument('assinatura'));

        if (! $a) {
            $this->error('Assinatura '.$this->argument('assinatura').' não existe.');

            return self::FAILURE;
        }
        if ($a->modo !== MonitoramentoAssinatura::MODO_FREQUENCIA || $a->grupo_id || $a->status !== 'ativo') {
            $this->error('Só migro assinatura de frequência, individual e ATIVA. Se está pausada (saldo ou decisão do dono), resolva a pausa antes: a Vigilância nasce ativa e cobraria na hora.');

            return self::FAILURE;
        }
        $alvo = $a->alvo();
        if (! $alvo || ! $a->user) {
            $this->error('Assinatura sem alvo ou sem dono.');

            return self::FAILURE;
        }

        $tipo = $a->cliente_id ? 'cliente' : 'participante';
        $parteRef = ['tipo' => $tipo, 'id' => (int) $alvo->getKey()];
        $documento = Documento::normalizar((string) $alvo->documento);
        $pessoa = strlen($documento) === 11 ? 'PF' : 'PJ';
        $declarada = $a->finalidadeSensivelVigente() !== null;

        // Classifica pela MESMA pergunta do gate; o que não for barrado por estes dois motivos fica.
        $paraVigilancia = [];
        $paraRepasse = [];
        $fica = [];
        foreach ($a->fontesSelecionadas() as $chave) {
            $motivo = $catalogo->motivoNaoMonitoravel($chave, $pessoa, $declarada, MonitoramentoAssinatura::MODO_FREQUENCIA);
            match ($motivo) {
                'tem_vigilancia' => $paraVigilancia[] = $chave,
                'repasse' => $paraRepasse[] = $chave,
                default => $fica[] = $chave,
            };
        }

        $this->line('Assinatura #'.$a->id.' · usuário '.$a->user_id.' · '.$a->frequencia_dias.' dia(s) · '.$a->status);
        $this->line('Alvo: '.$tipo.' '.$alvo->getKey().' — '.$a->nomeDoAlvo().' ('.$documento.')');
        $this->line('Custo atual do ciclo: R$ '.number_format($a->custoCiclo(), 2, ',', '.'));

        if ($paraVigilancia === [] && $paraRepasse === []) {
            $this->info('Nenhuma fonte desta assinatura é barrada pelo gate. Nada a migrar.');

            return self::SUCCESS;
        }

        // Resolve tribunal × grau pela fonte; só entra o par que a Vigilância aceita para ESTA parte.
        $destinos = [];
        foreach ($paraVigilancia as $chave) {
            $fonte = $catalogo->fonteDe($chave);
            $pares = [];
            $motivoRecusa = null;
            foreach ($fonte?->tribunaisAtendidos() ?? [] as $t) {
                foreach ($fonte->grausAtendidos() as $g) {
                    try {
                        $vigilancia->validarParteDestino($a->user, $parteRef, (string) $t, (int) $g);
                        $pares[] = ['tribunal' => (string) $t, 'grau' => (int) $g];
                    } catch (\RuntimeException $e) {
                        $motivoRecusa = $e->getMessage();
                    }
                }
            }
            if ($pares === []) {
                $this->error('Fonte '.$chave.': a Vigilância não aceita esta parte ('.($motivoRecusa ?? 'sem tribunal × grau').'). Nada foi alterado.');

                return self::FAILURE;
            }
            $destinos[$chave] = $pares;
        }

        $this->newLine();
        foreach ($destinos as $chave => $pares) {
            foreach ($pares as $p) {
                $preco = $vigilancia->precoPorVerificacao($a->user, $p['tribunal'], $p['grau'], $documento);
                $inclusa = $franquia->destinoElegivel($a->user, $p['tribunal'], $p['grau'], (int) $a->frequencia_dias, $documento) && $franquia->restante($a->user) > 0;
                $this->line('Vigilância: '.$chave.' -> tribunal '.$p['tribunal'].' grau '.$p['grau']
                    .', a cada '.$a->frequencia_dias.' dia(s), '
                    .'R$ '.number_format($preco, 2, ',', '.').' por verificação'
                    .($inclusa ? ' (cabe na franquia: R$ 0 para o cliente)' : '').'.');
            }
        }
        foreach ($paraRepasse as $chave) {
            $this->warn('Repasse: '.$chave.' paga emolumento de terceiros a cada ciclo e não tem Vigilância. Sai da assinatura; a consulta passa a ser sob demanda e o cliente precisa ser avisado.');
        }

        // O que o ciclo REALMENTE roda é `fontesDoCiclo()`: sensível sem finalidade declarada sai.
        // Se nada sobra depois desse filtro, deixar a assinatura ativa a faria cair em marcarErro e
        // se autopausar na 3ª falha — então é o caso de fonte única e ela é encerrada.
        $resto = $fica;
        $roda = $declarada ? $fica : array_values(array_diff($fica, $catalogo->chavesSensiveis()));
        $this->newLine();
        if ($roda === []) {
            $this->line('Resultado: a assinatura #'.$a->id.' seria ENCERRADA (fonte única). Histórico de consultas preservado.');
        } else {
            $this->line('Resultado: a assinatura #'.$a->id.' continua ATIVA só com: '.implode(', ', $resto).'. Histórico de consultas preservado.');
        }

        if (! $this->option('enviar')) {
            $this->newLine();
            $this->info('SECO — nada foi alterado. Para executar, repita com --enviar.');
            $this->warn('Atenção: --enviar contrata a Vigilância e dispara UMA verificação paga imediatamente por destino listado acima (o preço por verificação é o mostrado), antes do primeiro ciclo.');

            return self::SUCCESS;
        }

        // Vigilância primeiro: se falhar aqui, a assinatura original segue intacta e o comando pode
        // ser repetido (`assinar` devolve a Vigilância viva sem recontratar).
        // Cada `assinar` dispara uma varredura PAGA na hora, e uma transação não desfaz isso. Por
        // isso o que já foi criado é lembrado e NOMEADO se a seguinte falhar: dizer "nada foi
        // alterado" com uma Vigilância cobrando por baixo seria falso.
        $criadas = [];
        try {
            foreach ($destinos as $pares) {
                foreach ($pares as $p) {
                    $v = $vigilancia->assinar($a->user, $parteRef, $p['tribunal'], $p['grau'], (int) $a->frequencia_dias);
                    $criadas[] = '#'.$v->id.' ('.$p['tribunal'].' grau '.$p['grau'].')';
                    $this->info('Vigilância #'.$v->id.' ativa ('.$p['tribunal'].' grau '.$p['grau'].').');
                }
            }
        } catch (\Throwable $e) {
            $this->error('Vigilância não criada: '.$e->getMessage());
            $this->error($criadas === []
                ? 'Nenhuma Vigilância foi criada e a assinatura #'.$a->id.' não foi alterada.'
                : 'A assinatura #'.$a->id.' não foi alterada, mas já existem Vigilâncias ativas e cobrando: '.implode(', ', $criadas)
                    .'. Repita o comando (ele reaproveita as que já existem) ou cancele essas pelo painel.');

            return self::FAILURE;
        }

        if ($roda === []) {
            $a->cancelar();
            $this->info('Assinatura #'.$a->id.' encerrada.');
        } else {
            $a->update(['fontes' => array_values($resto)]);
            $this->info('Assinatura #'.$a->id.' segue ativa com '.count($resto).' fonte(s); novo custo do ciclo R$ '
                .number_format($a->fresh()->custoCiclo(), 2, ',', '.').'.');
        }

        return self::SUCCESS;
    }
}
