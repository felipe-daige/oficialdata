<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Services\Rpa\CanariosHttpPublicos;
use App\Services\Rpa\JuntasSessaoVigia;
use App\Services\Rpa\PainelSessoes;
use App\Support\Mail\Blocos;
use App\Support\Rpa\CatalogoSessoes;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;

/**
 * Mesmo canal de plantão para sessões, silêncio, processo e certificado. Cada motivo informa
 * a intervenção adequada; falha técnica não deve pedir login humano. Ver {@see JuntasSessaoVigia}.
 */
class JuntaSessaoCaiuAdmin extends Notification implements ShouldQueue
{
    use Concerns\RetentaAvisoOperacional, Queueable;

    /** @param list<string> $juntas chaves do catálogo (`jucees`, `jucemg`…) */
    public function __construct(public array $juntas, public string $motivo) {}

    public function via(object $notifiable): array
    {
        // Mesmo par dos outros avisos do RPA: o e-mail é o passo a passo, o Telegram é o cutucão.
        return ['mail', TelegramChannel::class];
    }

    /** Aviso da família DataJud: todos os alvos são índices dele. */
    private function soDataJud(): bool
    {
        return $this->juntas !== [] && array_filter($this->juntas, fn (string $j) => ! CanariosHttpPublicos::ehDataJud($j)) === [];
    }

    private function nomes(): string
    {
        if (count($this->juntas) > 5 && $this->soDataJud()) {
            return 'DataJud · '.count($this->juntas).' tribunais';
        }
        $nomes = array_map(fn (string $j) => JuntasSessaoVigia::catalogo()[$j] ?? strtoupper($j), $this->juntas);

        return $nomes === [] ? 'juntas' : implode(', ', $nomes);
    }

    private function abertura(): string
    {
        if ($this->soDataJud() && $this->motivo === 'falha_publica') {
            return 'A API pública do DataJud (CNJ) está sem responder há pelo menos '.intdiv(JuntasSessaoVigia::FALHA_DATAJUD_MINUTOS, 60).'h nestes tribunais. '
                .'O 429 costuma ser fila cheia no CNJ, não bloqueio nosso. Afeta só o histórico complementar do processo, sem cobrança. '
                .'É um aviso por queda, com lembrete diário, e outro quando todos voltarem.';
        }

        return match ($this->motivo) {
            'contrato_publico' => 'Uma entrada ou camada pública respondeu fora do contrato esperado. Confira campos, schema e endpoint; isto não comprova ausência de dados nem falha da consulta completa.',
            'autenticacao_publica' => 'A origem de dados públicos recusou autenticação (401, ou 403 da API DataJud). Confira a APIKey ou mudança de acesso. Não é resultado negativo; nenhum login humano foi tentado.',
            'configuracao_publica' => 'O canário de dados públicos está sem URL válida ou credencial de serviço configurada. Confira a mesma configuração usada pelo provider; não é uma resposta da origem.',
            'silencio_canario' => 'O canário público inscrito ultrapassou seu intervalo de 6h mais 20min sem relato. Confira scheduler, trava e logs; silêncio não prova queda da origem.',
            'falha_publica' => 'As verificações públicas estão sem aprovação há pelo menos 20min: rede, bloqueio ou resposta não reconhecida. Confira a saída e os logs; não é lista vazia nem sessão expirada.',
            'silencio' => 'Estes alvos ultrapassaram o prazo de relato: navegador 20 minutos, sessões eproc 35 minutos e ONR 80 minutos. Confira o processo de manutenção, o container e a conexão CDP; silêncio não prova sessão expirada.',
            'sem_chrome' => 'A manutenção não conseguiu conectar ao Chrome. Confira a porta CDP e o processo existente antes de pedir login ou reiniciar qualquer recurso.',
            'processo_parado' => 'O batimento deste processo está ausente, vencido ou inválido. Confira o processo e seu container; o navegador e a sessão podem continuar vivos.',
            'acesso_recusado' => 'A origem recusou o nível de acesso da conta gov.br. A sessão pode existir; confira a autorização e o nível exigido pela origem. Não é resultado vazio nem indisponibilidade geral.',
            'certificado_vencido' => 'O certificado A1 de sistema venceu. Integrações que dependem dele precisam de substituição do material e conferência dos perfis NSS, sem reiniciar os navegadores indiscriminadamente.',
            'certificado_a_vencer' => 'O certificado A1 de sistema vence em até 14 dias. Programe a renovação e a atualização das cópias usadas pelas integrações.',
            'certificado_invalido' => 'O certificado A1 de sistema está ausente ou não pôde ser lido. Confira arquivo, senha e permissões; isto não comprova recusa da origem.',
            'falha_tecnica' => 'Há falha técnica ou resposta não reconhecida há pelo menos '.JuntasSessaoVigia::FALHA_MINUTOS.' minutos. Confira rede, WAF, formulário e contrato; isto não é resultado negativo nem prova de sessão expirada.',
            'recuperou' => 'O componente voltou a apresentar sinal positivo após um incidente: marcador autenticado em sessão, batimento recente em processo ou entrada/schema aprovado em canário público. Isto não comprova renovação futura nem consulta comercial completa.',
            default => 'O alvo voltou à autenticação e não reentrou pelo SSO. Confira a sessão existente; login, CAPTCHA, 2FA ou autorização podem exigir intervenção humana.',
        };
    }

    /**
     * Uma linha por alvo do catálogo de sessões: último sinal bom (a hora real da queda) e o passo
     * exato de recuperação; na recuperação, quanto tempo ficou fora. Lido na hora do envio, do mesmo
     * cache que o vigia grava. Vazio quando nenhum alvo é de sessão (canários públicos).
     *
     * @return list<string>
     */
    private function porAlvo(): array
    {
        $linhas = [];
        foreach ($this->juntas as $alvo) {
            $sessao = CatalogoSessoes::sessaoDoSinal($alvo);
            if ($sessao === null) {
                continue;
            }
            $nome = JuntasSessaoVigia::catalogo()[$alvo] ?? $alvo;
            if ($this->motivo === 'recuperou') {
                $queda = (array) Cache::get("rpa:juntas:ultima_queda:{$alvo}", []);
                $linhas[] = $nome.': '.(isset($queda['minutos'])
                    ? 'ficou fora '.$queda['minutos'].' min (desde '.PainelSessoes::hora($queda['desde'] ?? null).').'
                    : 'voltou.');

                continue;
            }
            $estado = (array) Cache::get("rpa:juntas:estado:{$alvo}", []);
            $incidente = (array) Cache::get("rpa:juntas:incidente:{$alvo}", []);
            $linhas[] = $nome.', último sinal bom: '.PainelSessoes::hora($estado['vivo_em'] ?? $incidente['desde'] ?? null)
                .' (horário de São Paulo). O que fazer: '.CatalogoSessoes::passo($sessao, $this->motivo);
        }

        return $linhas;
    }

    private function passos(): string
    {
        $alvos = implode(',', $this->juntas) ?: 'jucees,jucemg';

        if ($this->motivo === 'recuperou') {
            return 'Incidente encerrado por sinal positivo do próprio alvo. Em canário público, apenas acesso/contrato conferidos, sem consulta por documento ou emissão. Acompanhe a próxima leitura; não é necessário reiniciar recursos.';
        }

        if (array_filter($this->juntas, fn ($alvo) => str_starts_with($alvo, 'http_')) !== []) {
            return 'Confira os registros de rpa:canario-publico e o contrato do órgão. Sondas GET sem alvo; DataJud usa POST size=0/match_none, sem processo. Não há solver, emissão ou login humano. APIKey recusada exige conferir rotação/configuração, sem divulgar o segredo. Preserve os recursos existentes. O monitor não altera preço, oferta ou gates.';
        }

        if ($this->motivo === 'processo_parado') {
            return 'Confira o status.json do componente e os logs do atendente. Reative apenas o processo afetado se necessário, preservando o Chrome, o perfil e as abas. Não é um pedido de novo login.';
        }
        if (str_starts_with($this->motivo, 'certificado_')) {
            return 'Substitua o certificado de sistema pelo procedimento operacional, confira a validade e as cópias nos executores. Não envie PFX, senha ou chave privada em mensagens. Lembrete diário até normalizar.';
        }

        return 'O que fazer: conferir `docker/rpa/ferramentas/login-humano-vnc.sh manter-status --rotulo ROTULO_EXISTENTE`. '
            .'Preserve perfis e abas. Se o processo parou, use a porta do Chrome ativo; se o alvo exigir humano, religue o VNC nesse Chrome. '
            .'Depois, se necessário, `encadear --rotulo ROTULO_EXISTENTE --alvos '.$alvos.'` e `manter --rotulo ROTULO_EXISTENTE --alvos '
            .$alvos.'`'.(in_array('ccc', $this->juntas, true) ? ' e `atendente --rotulo govbr` (o CCC só responde com o atendente de pé)' : '')
            .(in_array('mte', $this->juntas, true) ? ' e `atendente --rotulo govbr --qual mte` (a certidão do MTE só sai com ele de pé)' : '')
            .'. Passo a passo em docs/plataforma/rpa/playbook-rpa-novo.md §1.1.4.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $recuperou = $this->motivo === 'recuperou';
        $assunto = ($recuperou ? '[RECUPEROU] ' : '[AÇÃO] ').$this->motivo.': '.$this->nomes();

        $mensagem = Blocos::comEtiqueta(new MailMessage, $recuperou ? 'Recuperação' : 'Ação necessária', $recuperou ? '#16a34a' : '#dc2626')
            ->subject($assunto)
            ->greeting($recuperou ? 'Sinal positivo recuperado.' : 'Integração precisa de atenção.')
            ->line($this->abertura())
            ->line(Blocos::ficha(['Alvos' => $this->nomes(), 'Motivo' => $this->motivo], 'Ocorrência'));

        $porAlvo = $this->porAlvo();
        foreach ($porAlvo as $linha) {
            $mensagem->line($linha);
        }
        // Passo genérico só onde o catálogo não cobre (canários públicos) ou na recuperação.
        if ($porAlvo === [] || $recuperou) {
            $mensagem->line($this->passos());
        }

        return $mensagem->action('Abrir painel de sessões', route('app.admin.fontes', ['ver' => 'inventario']));
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make(
            $this->motivo.': '.$this->nomes(),
            $this->motivo === 'recuperou' ? '🟢 Recuperação' : '🔴 Ação necessária',
        )
            ->linha($this->abertura())
            ->linha(implode("\n", $this->porAlvo()) ?: ($this->motivo === 'recuperou' ? 'Incidente encerrado.' : 'Preserve o Chrome e confira o motivo antes de agir.'))
            ->linha('Painel: '.route('app.admin.fontes', ['ver' => 'inventario']));
    }
}
