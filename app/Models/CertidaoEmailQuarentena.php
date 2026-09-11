<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * E-mail que chegou na caixa de sistema (trilha 2 etapas) mas NÃO casou com um CertidaoPedido
 * aberto — remetente fora da allowlist, sem match ou match ambíguo. Fica p/ revisão manual; nunca
 * se chuta um pedido. docs/verticais/advocacia/certidoes.md.
 *
 * **Acionável = tem PDF anexo.** A ação do operador é casar o PDF com um pedido pago ou descartar;
 * sem anexo não há o que casar nem o que arquivar. E-mail intermediário do tribunal
 * ("Pedido de Certidão Aceito") e marketing de terceiro chegavam aqui e faziam a fila crescer com
 * itens que ninguém podia resolver — 18 pendentes, zero com anexo, badge vermelho permanente.
 * Hoje o sem-anexo é registrado JÁ RESOLVIDO (`MOTIVO_SEM_ANEXO`): a trilha continua auditável,
 * mas não entra na fila nem no badge.
 */
class CertidaoEmailQuarentena extends Model
{
    protected $table = 'certidao_emails_quarentena';

    public const MOTIVO_REMETENTE = 'remetente_nao_permitido';

    public const MOTIVO_SEM_MATCH = 'sem_match';

    public const MOTIVO_AMBIGUO = 'multiplos_matches';

    /** E-mail sem PDF anexo: arquivado direto, fora da fila (não é acionável). */
    public const MOTIVO_SEM_ANEXO = 'sem_anexo';

    /**
     * Cópia de certidão que JÁ foi entregue por outra via — reconhecida pelo código de validação
     * de dentro do PDF, que a consulta síncrona gravou no `consulta_resultados`. Arquivada direto,
     * fora da fila: não há decisão a tomar sobre um documento que o cliente já tem.
     *
     * É o caso dominante nesta caixa: o CJF manda cópia de cortesia de TODA certidão, inclusive das
     * que saíram na hora pela API. As 19 linhas paradas em 2026-09-09 eram todas isso.
     */
    public const MOTIVO_DUPLICATA = 'duplicata_entregue';

    protected $fillable = [
        'message_id', 'remetente', 'assunto', 'resumo', 'anexo_path',
        'motivo', 'recebido_em', 'resolvido_em', 'resolvido_pedido_id',
    ];

    protected function casts(): array
    {
        return [
            'recebido_em' => 'datetime',
            'resolvido_em' => 'datetime',
        ];
    }

    /**
     * Fila real do operador: em aberto E com PDF para conferir.
     *
     * O filtro por `anexo_path` também cobre as linhas LEGADAS (gravadas antes da regra), sem
     * precisar mexer em dado de produção.
     */
    public function scopeAcionaveis(Builder $q): Builder
    {
        return $q->whereNull('resolvido_em')->whereNotNull('anexo_path');
    }

    /** Em aberto mas sem anexo: legado/ruído. Listado à parte, colapsado, sem badge. */
    public function scopeSemAnexoEmAberto(Builder $q): Builder
    {
        return $q->whereNull('resolvido_em')->whereNull('anexo_path');
    }

    /**
     * Tipo de certidão que este e-mail provavelmente traz, derivado do REMETENTE — `certidao_trf`
     * para o CJF, `certidao_tjsp*` para o TJSP, e assim por diante.
     *
     * Serve de trava do casamento manual: com ele a tela oferece só pedidos do mesmo órgão. Sem
     * isso, o select listava TODO pedido aberto e dava para fechar uma certidão florestal do IEF-MG
     * com um PDF da Justiça Federal — o cliente receberia o documento de outra pessoa e o pedido de
     * verdade morreria dado como entregue. Foi o estado da tela até 2026-09-09.
     *
     * `null` = remetente que não mapeia órgão nenhum (spam que passou pela allowlist): aí não há
     * pedido compatível e sobra só descartar, que é o desfecho correto.
     */
    public function tipoProvavel(): ?string
    {
        $dominio = strtolower((string) strrchr((string) $this->remetente, '@'));

        return match (true) {
            str_contains($dominio, 'cjf.jus.br') => 'certidao_trf',
            str_contains($dominio, 'trf6.jus.br') => 'certidao_trf6',
            str_contains($dominio, 'tjsp.jus.br') => 'certidao_tjsp',
            str_contains($dominio, 'tjmg.jus.br') => 'certidao_tjmg',
            str_contains($dominio, 'ief.mg.gov.br'), str_contains($dominio, 'meioambiente.mg.gov.br') => 'certidao_florestal_mg',
            default => null,
        };
    }

    /**
     * Assunto legível. O IMAP entrega o cabeçalho codificado em MIME
     * (`=?utf-8?Q?Certid=C3=A3o?= n. 2134909 gerada`) e a tela mostrava isso cru — o operador
     * precisava decodificar de cabeça justamente o campo que identifica o e-mail.
     */
    public function getAssuntoLegivelAttribute(): string
    {
        $bruto = (string) $this->assunto;
        if ($bruto === '' || ! str_contains($bruto, '=?')) {
            return $bruto;
        }

        $decodificado = @mb_decode_mimeheader($bruto);

        return $decodificado !== false && $decodificado !== '' ? $decodificado : $bruto;
    }
}
