<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Contracts\FonteVendaBloqueada;
use App\Services\Rpa\SessaoEprocGovbr;
use App\Support\Documento;
use Carbon\CarbonInterface;

/**
 * Certidões do TJMS que saíram do SAJ e passaram ao portal eproc (`certidoes.tjms.jus.br`, o mesmo
 * sistema do TJSP): cível (`modelo[]` 1), falências (4) e inventários (7). 23/11/2026.
 *
 * O SAJ do TJMS retirou os modelos 91, 93 e 95 (`abrirCadastro.do` só oferece 92 e 94). As chaves
 * comerciais são as mesmas; só a porta de execução mudou. O PDF cobre os DOIS acervos ("nos
 * sistemas EPROC/SAJ"), então a ressalva "sem eproc" do antigo documento deixou de valer.
 *
 * ## PF pede "somente com CPF"
 *
 * 🔴 No formulário, `nome_mae_nao_tem` e `nome_pai_nao_tem` não são "não conheço": são "Declaro não
 * possuir esse genitor no registro civil", e o PDF imprime a frase (pedidos 13756-13758). O modo
 * "Requisitar somente com CPF" do próprio portal dispensa filiação, RG e endereço, e o documento sai
 * só com nome e CPF (pedidos 13763, 13765 e 13767, CPF do dono, 23/11/2026). Desde 24/11 quem monta
 * isso é a base, para o TJSP também ({@see EprocCertidaoDiretaFonteBase::params()}).
 *
 * ## Teto diário
 *
 * Todo pedido sai pela conta gov.br da casa. Felipe decidiu em 24/11/2026: no máximo 50 pedidos por
 * dia (tela e API somadas, dia de São Paulo), para o tribunal não estranhar o volume e bloquear a
 * conta. Atingido, a venda é recusada antes do débito, e o job que já estava na fila não protocola.
 *
 * ## Sem revenda por baixo
 *
 * A revenda (`tribunal/tjms/pedido-cert`) pede o modelo "WEB - Ação Cível", que o SAJ não tem mais.
 * Com a sessão gov.br da casa caída, o pedido é recusado sem cobrança ({@see self::semSessao()}) e
 * nunca vai para a paga. A sessão dura 2 h, rolante, mantida pelo agendador (`--tribunal=tjms`).
 *
 * ⚠️ Todo PDF imprime "Solicitado por" com o nome e o CPF mascarado do titular da conta gov.br, como
 * no TJSP. Aceito pelo Felipe em 24/11/2026, com aviso no card e na doc da API; o PDF segue sem edição.
 */
abstract class TjmsEprocDistribuicaoFonteBase extends EprocCertidaoDiretaFonteBase implements FonteVendaBloqueada
{
    protected function tribunal(): string
    {
        return 'tjms';
    }

    protected function instanciaEsperada(): string
    {
        return 'Primeiro Grau';
    }

    /** PJ saiu provada (pedidos 153-155); PF depende da chave em `advocacia.fontes_pf_liberadas`. */
    public function aceitaPessoa(): array
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_pf_liberadas', []), true) ? ['PF', 'PJ'] : ['PJ'];
    }

    /**
     * Diferente do TJSP, não olha a sessão: sem ela a direta continua sendo o caminho e recusa em
     * `aplicavelPara()`. Se a sessão decidisse aqui, o `CaminhoDiretoResolver` mandaria o pedido à
     * revenda.
     */
    public function protocoloPronto(): bool
    {
        return $this->pronta() && $this->protocoloLigado();
    }

    /**
     * O PEDIDO sai por aqui? Só config, sem rede: quem pergunta é `CustoFonte`, de dentro do laço do
     * catálogo. Sem revenda por baixo, ligado o protocolo o ciclo não tem chamada paga, e a linha
     * antiga de `custo_provedor_ciclo.certidao_tjms` (R$ 0,44, do SAJ pela InfoSimples) deixa de
     * valer. Sem este método a certidão cível saía da cota diária e o assinante pagava R$ 4,90
     * (09/12/2026), enquanto falências e inventários, pela mesma porta, ficavam na cota.
     */
    public function protocoloDiretoConfigurado(): bool
    {
        return $this->protocoloLigado();
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ! $this->semSessao() && $this->dadosBastam($alvo) && ! $this->tetoDiarioAtingido();
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (($semSessao = $this->motivoVendaBloqueada($alvo)) !== null) {
            return $semSessao;
        }

        if ($this->ehPf($alvo)) {
            return in_array('PF', $this->aceitaPessoa(), true)
                ? 'O TJMS exige o nome completo do consultado para emitir a certidão por CPF.'
                : 'Esta certidão do TJMS por CPF ainda não está liberada nesta plataforma.';
        }

        return 'Falta razão social, CNPJ, UF ou município da sede para pedir a certidão ao TJMS.';
    }

    /**
     * Sessão caída ou teto do dia atingido recusam a compra na porta (tela e API), em vez de cobrar,
     * falhar no job e estornar.
     */
    public function motivoVendaBloqueada(array $alvo): ?string
    {
        if ($this->semSessao()) {
            return 'O portal de certidões do TJMS está sem sessão ativa no momento: nada foi solicitado e nada foi cobrado. Tente novamente mais tarde.';
        }

        return $this->tetoDiarioAtingido()
            ? 'O limite diário de pedidos ao portal de certidões do TJMS foi atingido: nada foi solicitado e nada foi cobrado. Tente novamente amanhã.'
            : null;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $saida = parent::normalizar($raw, $status);

        if ($status === 'sucesso' && isset($saida[$this->chave()])) {
            $saida[$this->chave()]['mensagem'] = 'Certidão solicitada ao TJMS no sistema eproc. O tribunal não declara prazo; '
                .'a emissão automática costuma sair em minutos. Você será avisado quando ela estiver disponível.';
        }

        return $saida;
    }

    /** O prazo de 5 dias úteis da base é do e-mail do TJSP; o TJMS não declara prazo. */
    public function mensagemAguardando(CarbonInterface $proxima, CarbonInterface $solicitado): string
    {
        $prox = $proxima->copy()->setTimezone('America/Sao_Paulo');

        return 'Aguardando o TJMS, que não declara prazo. Próxima conferência: '.$prox->format('d/m').' às '.$prox->format('H:i').'.';
    }

    /** Só vale com o protocolo ligado: desligado, quem responde é a trava do provider. */
    private function semSessao(): bool
    {
        return $this->protocoloLigado() && ! SessaoEprocGovbr::viva($this->tribunal());
    }

    /**
     * Pedidos que a casa já fez hoje ao portal eproc do TJMS (todo `CertidaoPedido` conferido por ele,
     * qualquer cliente), contra `consultas.providers.eproc_certidoes.teto_diario.tjms`. Zero desliga.
     * O dia é o de São Paulo, convertido para UTC porque a coluna guarda UTC.
     */
    private function tetoDiarioAtingido(): bool
    {
        $teto = (int) config('consultas.providers.eproc_certidoes.teto_diario.'.$this->tribunal(), 0);

        if ($teto <= 0 || ! $this->protocoloLigado()) {
            return false;
        }

        return CertidaoPedido::query()
            ->where('slug_obter', $this->slugObter([]))
            ->where('created_at', '>=', now('America/Sao_Paulo')->startOfDay()->utc())
            ->count() >= $teto;
    }

    private function protocoloLigado(): bool
    {
        return (bool) config('consultas.providers.eproc_certidoes.protocolo_direto', false);
    }

    private function dadosBastam(array $alvo): bool
    {
        if (! $this->ehPf($alvo)) {
            return parent::aplicavelPara($alvo);
        }

        return in_array('PF', $this->aceitaPessoa(), true)
            && filled(config('advocacia.email_solicitante'))
            && trim((string) ($this->comNomePf($alvo)['razao_social'] ?? '')) !== '';
    }

    private function ehPf(array $alvo): bool
    {
        return Documento::ehCpf(Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? '')));
    }

    /** O alvo PF traz o nome em `nome`; a base lê `razao_social` primeiro, e vazio ali esconderia o nome. */
    private function comNomePf(array $alvo): array
    {
        $nome = trim((string) ($alvo['nome'] ?? ''));

        return ['razao_social' => $nome !== '' ? $nome : trim((string) ($alvo['razao_social'] ?? ''))] + $alvo;
    }
}
