<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;

/**
 * Análise Fiscal — chave LEGADA, mantida só para o histórico não quebrar.
 *
 * Até 2026-09-03 era consulta PAGA (R$ 1,00) que desbloqueava o raio-X tributário derivado dos
 * MESMOS dados da chamada cadastral grátis (minhareceita): regime tributário (+ histórico e
 * estimativa), histórico no Simples, QSA detalhado, CNAEs secundários e parecer. O split existia
 * só para cobrar a descoberta do regime; a decisão comercial foi revertida e tudo isso voltou
 * para a `CadastroFonte`, grátis, numa consulta só. O ponteiro antigo era para
 * `docs/verticais/advocacia/certidoes.md`, que nunca falou desta fonte — quem descreve o card e o
 * que ele entrega hoje é `config/advocacia.php` (`catalogo_fontes.cadastro`, `grupos.fiscal`).
 *
 * Por que a classe continua registrada: 5 lotes, 3 kits e os presets guardam a chave
 * `analise_fiscal`. Uma chave sem fonte no registry é justamente o furo que derrubou o lote 518
 * (`FonteRegistry::atributosSemFonteDe`) — some sem bloco e sem estorno. Então ela fica: derivada,
 * grátis (`advocacia.precos`), sem atributo próprio (quem fornece é o cadastro) e fora da vitrine.
 *
 * ⚠️ `fornece()` DEVE continuar vazio: declarar os mesmos atributos do cadastro faz `porAtributo`
 * sobrescrever em silêncio (memory `project_fonte_registry_colisao_fornece`) e o job resolveria o
 * regime para uma fonte derivada que ele mesmo pula.
 */
class AnaliseFiscalFonte implements Fonte
{
    public const CHAVE = 'analise_fiscal';

    /**
     * Chaves do bloco do CADASTRO que esta análise desbloqueava enquanto era paga.
     *
     * ⚠️ NÃO REMOVER sem commitar junto o `ProcessarConsultaJob`: o `if (! $analiseComprada)` de lá
     * ainda cita esta constante. O ramo virou inalcançável — `regime_tributario` agora sai de
     * `CadastroFonte::fornece()`, então a sentinela está sempre presente e nada é descartado —, mas
     * uma constante ausente citada em código vivo é fatal se o ramo for alcançado.
     *
     * @var list<string>
     */
    public const CHAVES_BLOQUEADAS = [
        'regime_tributario',
        'regime_tributario_nota',
        'regime_tributario_origem',
        'regime_tributario_historico',
        'historico_simples',
        'simples_nacional',
        'data_opcao_simples',
        'data_exclusao_simples',
        'mei',
    ];

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function fornece(): array
    {
        // Vazio de propósito — ver o ⚠️ do docblock. Os 6 atributos que estavam aqui foram para
        // `CadastroFonte::fornece()` em 2026-09-03.
        return [];
    }

    public function provider(): string
    {
        return 'derivado'; // sem chamada externa — deriva dos dados do cadastro
    }

    public function slug(): string
    {
        return '';
    }

    public function slugPara(array $alvo): string
    {
        return '';
    }

    public function params(array $alvo): array
    {
        return [];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return []; // nunca produz bloco próprio — o dado vive no bloco `cadastro`
    }

    public function custoCreditos(): float
    {
        return 0; // derivada: sem custo interno de provedor
    }

    /** Deriva do cadastro/regime PJ (EFD, CNAE, S.A.); sem análogo PF. */
    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return true; // grátis no provedor (deriva do cadastro), sempre disponível
    }

    public function aplicavelPara(array $alvo): bool
    {
        return true;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Análise fiscal indisponível.';
    }
}
