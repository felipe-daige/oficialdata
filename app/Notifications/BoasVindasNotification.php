<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use App\Support\TextoOficial;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Boas-vindas ao novo usuário. Disparada de AuthController::createTrialAccount DEPOIS do
 * DB::commit(). Desde 2026-09-30 o cadastro não concede saldo: o e-mail convida para o bônus
 * de qualificação (docs/produtos/bonus-qualificacao.md). Valores comerciais sempre em R$.
 *
 * 🔴 **Os primeiros passos saem da PERSONA do cadastro, não de uma lista fixa.** Até 2026-11-09
 * os três passos eram "consulte um CNPJ / importe um SPED / ligue o monitoramento" para todo
 * mundo — texto de contador mandado para a base inteira, que tinha 13 advogados e 8 imobiliárias
 * contra 2 contadores. Além de errar o caso, invertia a ordem de comunicação do produto
 * (advogado primeiro, imobiliária depois, contador por último — decisão de 2026-09-30 no
 * `CLAUDE.md`). `users.persona` é escrito no signup por `AuthController::personaDoPedido`, e
 * quando ele falta (34 contas antigas) vale o roteiro genérico, que não presume vertical.
 *
 * 🔴 **A pergunta final é ABERTA de propósito.** "Não sabe qual consulta usar?" fechava a porta
 * nas consultas, e a maior parte do catálogo não é consulta: é processo, prazo, vigilância,
 * matrícula, levantamento de bens, SPED, API. A segunda pergunta — o que a pessoa procurou e
 * não achou — é a única entrada barata para descobrir fonte faltando.
 */
class BoasVindasNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Teto do bônus de qualificação. Hoje {@see \App\Support\TrialOferta::maximo()} devolve
     * R$ 0,00 (o trial aprovado empresta o PLANO, não saldo), então o valor não é exibido —
     * o parâmetro fica pelo chamador e pelos testes que ainda o passam.
     */
    public function __construct(public float $bonusMaximo = 0.0) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Conta ativada');
        $nome = TextoOficial::nomePessoa((string) ($notifiable->name ?? ''));

        return $mail
            ->subject('Sua conta OficialData está pronta')
            ->greeting('Bem-vindo'.($nome ? ', '.$nome : '').'.')
            ->line('Sua conta gratuita está no ar, **sem cartão e sem cobrança automática**.')
            ->line(Blocos::hero(
                config('trial.validade_dias').' dias',
                'Trial do '.\App\Support\TrialOferta::plano().' após aprovação',
                'Responda o formulário e aguarde a aprovação manual',
                Blocos::VERDE
            ))
            ->action('Solicitar trial', url('/app/ganhe-saldo'))
            ->line('Confirme seu e-mail para solicitar o trial. A aprovação não concede saldo.')
            ->line('## Por onde começar')
            ->line(Blocos::passos($this->passos($notifiable)))
            ->line($this->atalhos($notifiable))
            ->line('## E o que você precisa resolver?')
            ->line(
                'A plataforma não é só consulta de documento: tem acompanhamento de processo, '
                .'agenda de prazos e audiências, vigilância de parte, matrícula de imóvel, '
                .'levantamento de bens, importação de SPED e API para integrar no seu sistema.'
            )
            ->line(Blocos::aviso(
                'Responda este e-mail com duas coisas',
                'Primeira: o caso real que te trouxe aqui, em uma linha — um processo para '
                .'acompanhar, uma parte para investigar, um imóvel, uma certidão, um fechamento. '
                .'Segunda: o que você já procurou e não achou aqui dentro, inclusive tribunal, '
                .'cartório ou órgão que falta. A primeira vira um caminho pronto para o seu caso; '
                .'a segunda entra na fila do que vamos cobrir. Quem lê é gente, não robô.',
                'info'
            ));
    }

    /**
     * Os três primeiros passos da vertical que a pessoa declarou no cadastro.
     *
     * Nenhum passo promete o que o Gratuito não abre sozinho: todos levam a uma tela, e o que
     * custa (certidão, matrícula, bens) é escolha dentro dela.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function passos(object $notifiable): array
    {
        return match ((string) ($notifiable->persona ?? '')) {
            'advogado' => [
                ['Puxe um processo pelo número ou pela sua OAB', 'Em Processos. Vem a movimentação classificada, as partes e a linha do tempo — não só "mudou algo".'],
                ['Levante a parte contrária', 'Certidões judiciais, protestos, CNDT e federais em Consultas; imóveis e vínculos em Investigação, antes de executar.'],
                ['Ligue a vigilância e a agenda', 'O processo passa a ser reconsultado sozinho, e prazos e audiências caem em Prazos, exportáveis para o seu calendário.'],
            ],
            'imobiliaria' => [
                ['Abra a matrícula do imóvel', 'Em Consultas, pelo registro de imóveis: pesquisa prévia, visualização da matrícula e certidão de inteiro teor com fé pública.'],
                ['Confira quem assina', 'Vendedor antes da escritura ou candidato à locação: certidões, situação cadastral e processos da parte, em uma passada.'],
                ['Ligue a vigilância da parte', 'Processo novo contra quem está no negócio chega como aviso, não como surpresa depois do contrato.'],
            ],
            'contador' => [
                ['Consulte um CNPJ', 'Um cliente ou fornecedor. Sai o Score de Risco com certidões, situação cadastral e regime tributário.'],
                ['Importe um SPED (EFD) ou XML', 'O BI Fiscal abre com faturamento, carga tributária e as divergências entre o que foi apurado e o que foi escriturado.'],
                ['Confira as notas na SEFAZ e ligue o monitoramento', 'O Clearance compara o que foi declarado com o que a SEFAZ tem, e seus CNPJs críticos passam a ser reconsultados sozinhos.'],
            ],
            'empresa' => [
                ['Veja a regularidade da sua própria empresa', 'Em Consultas. Certidões federais, estadual, municipal, FGTS e CNDT no mesmo lote — é o pacote que licitação pede.'],
                ['Avalie quem você vai contratar', 'Fornecedor ou cliente antes de fechar: situação cadastral, certidões, protestos e processos.'],
                ['Acompanhe os processos da empresa', 'Em Processos, com vigilância ligada: movimentação e prazo chegam como aviso.'],
            ],
            default => [
                ['Consulte um CPF ou CNPJ', 'Em Consultas. Sai a situação cadastral e você escolhe quais certidões tirar junto.'],
                ['Acompanhe um processo', 'Em Processos, pelo número ou pela parte, com a movimentação classificada e os prazos na agenda.'],
                ['Levante bens e vínculos', 'Em Investigação: imóveis por CPF/CNPJ, sócios e empresas ligadas à pessoa.'],
            ],
        };
    }

    /** Atalhos diretos: o único botão do e-mail está gasto no trial, e a tela certa varia por vertical. */
    private function atalhos(object $notifiable): string
    {
        $links = match ((string) ($notifiable->persona ?? '')) {
            'advogado' => [['Processos', '/app/processos'], ['Consultas', '/app/consultas'], ['Investigação', '/app/investigacao'], ['Prazos', '/app/prazos']],
            'imobiliaria' => [['Consultas e matrículas', '/app/consultas'], ['Processos', '/app/processos'], ['Prazos', '/app/prazos']],
            'contador' => [['Consultas', '/app/consultas'], ['Importar SPED', '/app/importacao/efd'], ['Clearance', '/app/clearance/buscar'], ['BI Fiscal', '/app/bi/dashboard']],
            'empresa' => [['Consultas', '/app/consultas'], ['Processos', '/app/processos'], ['Investigação', '/app/investigacao']],
            default => [['Consultas', '/app/consultas'], ['Processos', '/app/processos'], ['Investigação', '/app/investigacao']],
        };

        return 'Atalhos: '.implode(' · ', array_map(
            fn (array $l) => '['.$l[0].']('.url($l[1]).')',
            $links
        ));
    }
}
