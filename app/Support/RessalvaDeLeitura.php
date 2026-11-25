<?php

namespace App\Support;

/**
 * O que o cliente precisa saber para LER o resultado de uma fonte — não para decidir comprá-la.
 *
 * 🔴 **Existe porque o card não sobrevive à compra.** As ressalvas moram nos chips de
 * `advocacia.catalogo_fontes.{chave}.especificidades`, que só a vitrine e a tela de seleção leem.
 * Os e-mails de entrega recebem `chave` + `status` e mais nada, então saía *"Certidão Cível TJMG —
 * Negativa"* sobre um documento que cobre UMA das 298 comarcas do estado, e *"Nada consta contra o
 * documento consultado"* em cartão grande sobre uma criminal que só acusa condenação transitada em
 * julgado. E-mail é o canal que se encaminha e se arquiva: é onde a ressalva mais importa.
 *
 * 🔴 **A frase mora no PRÓPRIO chip**, no campo `leitura`, ao lado do texto que ela resume — assim
 * quem edita um vê o outro, e fonte nova que declara o chip já nasce coberta. Ela é curta de
 * propósito: o texto do chip fala com quem ainda vai COMPRAR ("escolha a comarca…") e é longo
 * demais para um e-mail que o Gmail corta em ~102 KB.
 *
 * ⚠️ Nem todo chip tem `leitura`. Aviso de COMPRA ("contém a cível", "exige mãe e gênero") não é
 * ressalva de leitura: depois da compra ele é ruído, e ruído é o que faz a ressalva de verdade
 * deixar de ser lida.
 *
 * Mesmo desenho do {@see FonteSemVeredito}: a lista não é da tela nem do e-mail, é do DOMÍNIO, e
 * consumidor novo lê daqui.
 */
final class RessalvaDeLeitura
{
    /**
     * As ressalvas de leitura desta fonte, na ordem em que o card as declara.
     *
     * @return list<string>
     */
    public static function de(string $chave): array
    {
        return array_column(self::itens($chave), 'texto');
    }

    /**
     * O mesmo, com o COMPLEMENTO de cada ressalva: a fonte que preenche a lacuna que ela nomeia.
     *
     * 🔴 O complemento mora no mesmo chip da frase (campo `complemento`) porque as duas afirmam a
     * mesma coisa por lados opostos — "esta certidão não cobre X" e "quem cobre X é aquela fonte".
     * Separados, um envelheceria sem o outro.
     *
     * ⚠️ Nem toda ressalva tem complemento, e forçar um seria pior que não ter: a criminal do TJDFT
     * avisa que processo em curso não aparece, e **não existe** pesquisa processual do TJDFT no
     * catálogo. O campo fica vazio até existir.
     *
     * @return list<array{texto: string, complemento: ?string}>
     */
    public static function itens(string $chave): array
    {
        $itens = [];

        foreach ((array) config('advocacia.catalogo_fontes.'.trim($chave).'.especificidades', []) as $chip) {
            $frase = is_array($chip) ? trim((string) ($chip['leitura'] ?? '')) : '';

            if ($frase === '' || in_array($frase, array_column($itens, 'texto'), true)) {
                continue;
            }

            $complemento = trim((string) ($chip['complemento'] ?? ''));

            $itens[] = ['texto' => $frase, 'complemento' => $complemento !== '' ? $complemento : null];
        }

        return $itens;
    }

    /**
     * As ressalvas que VALEM para este desfecho — vazio quando não há documento a ler.
     *
     * Fonte que não rodou (`INDISPONIVEL`), que ainda está sendo emitida (`Em andamento`) ou que não
     * gravou status não entregou documento nenhum: uma ressalva sobre o alcance da certidão ali
     * explicaria um papel que o cliente não tem.
     *
     * @return list<string>
     */
    public static function paraDesfecho(string $chave, ?string $status): array
    {
        $status = trim((string) $status);

        if ($status === '') {
            return [];
        }

        $label = CertidaoBadge::classificar($status)['label'] ?? '';

        return in_array($label, ['Indisponível', '-', CertidaoBadge::STATUS_EM_ANDAMENTO], true)
            ? []
            : self::de($chave);
    }

    /**
     * As ressalvas que valem para este desfecho, COM o complemento de cada uma.
     *
     * @return list<array{texto: string, complemento: ?string}>
     */
    public static function itensParaDesfecho(string $chave, ?string $status): array
    {
        $frases = self::paraDesfecho($chave, $status);

        return $frases === []
            ? []
            : array_values(array_filter(self::itens($chave), fn (array $i) => in_array($i['texto'], $frases, true)));
    }
}
