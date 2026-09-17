<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRJ · Certidão de distribuição de **Ações Criminais** pelo CJE (competência `CR`).
 *
 * O documento real (`2026.6936764.950-1`, Comarca da Capital, 2026-09-17) lista SETE classes — as
 * quatro que o menu do portal anuncia (Varas Criminais, Júri, Juizados Especiais Criminais e
 * Violência Doméstica e Familiar), mais crime organizado, crimes contra criança e adolescente e as
 * Auditorias da Justiça Militar.
 *
 * ⚠️ **A Justiça Militar sai com ressalva impressa na certidão:** *"informação certificada somente
 * pelo Distribuidor da Capital"*. Pedida numa comarca do interior, a certidão NÃO responde por ela —
 * está declarado no card com peso 3, porque muda o que o comprador recebe.
 *
 * ⚠️ **A finalidade é lista PRÓPRIA da competência, e a criminal não tem "Outros".** São 43 no
 * interior, quase todas nominais (arma de fogo, motorista, visita a presídio); a mais próxima de
 * uma due diligence é `27` *Licitação*. Na Capital vale a lista genérica de 68, onde existe `172`
 * *Auditoria*. Mandar o id de outra competência leva o assistente de volta à tela, sem recado.
 *
 * 🔴 **Isto NÃO é folha de antecedentes criminais.** A certidão diz o que foi DISTRIBUÍDO na
 * comarca — inquérito e ação penal em curso constam —, e é outra coisa do que a certidão de
 * antecedentes da polícia ou a Certidão Nacional Criminal do gov.br (Resolução CNJ 665/2025), que é
 * biométrica e só existe para pessoa física.
 */
class TjrjCriminalDiretaFonte extends TjrjDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrj_criminal';
    }

    protected function competencia(): string
    {
        return 'CR';
    }

    /** `Licitação` — a finalidade genérica que a lista criminal do interior oferece. */
    protected function finalidadeInterior(): string
    {
        return (string) config('advocacia.tjrj.finalidade_criminal_interior', '27');
    }

    /** `Auditoria`, da lista genérica de 68 da Capital — a mesma que a cível usa. */
    protected function finalidadeCapital(): string
    {
        return (string) config('advocacia.tjrj.finalidade_criminal_capital', '172');
    }

    protected function objeto(): string
    {
        return 'ações criminais';
    }

    /** O PDF real declara **`Modelo Criminal`** no cabeçalho (`2026.6936764.950-1`, 2026-09-17). */
    protected function natureza(): string
    {
        return '/^Criminal/iu';
    }
}
