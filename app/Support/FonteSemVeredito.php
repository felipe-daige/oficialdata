<?php

namespace App\Support;

/**
 * As fontes que respondem *o que tem*, não *se está em dia* — e que por isso NÃO recebem veredito
 * de regularidade.
 *
 * 🔴 **Existe porque o badge inverte o sinal nelas.** Boa parte grava `status: "Positiva"` para
 * dizer "encontrei", e o {@see CertidaoBadge} lê "positiva" como certidão positiva = dívida. Sem
 * esta lista, ACHAR os três carros, as marcas ou a ficha de contatos do alvo — exatamente o que o
 * cliente pagou para descobrir — sai carimbado **"Irregular" em vermelho**; e na ausência do dado
 * sai **"Regular" verde**, atestando uma regularidade que fonte nenhuma aqui certifica.
 *
 * 🔴 **Fonte única entre a TELA e o E-MAIL.** A lista nasceu privada no
 * {@see \App\Services\Consultas\ResultadoDetalhePresenter} e o aviso de entrega do lote não a
 * enxergava: classificava toda fonte pelo `CertidaoBadge` e mandava *"Apontamentos encontrados ·
 * Positiva (Irregular)"* sobre a ficha investigativa de um CPF (lote 516). Consumidor novo lê
 * daqui — nunca recopia a lista.
 */
class FonteSemVeredito
{
    /** @var list<string> */
    public const CHAVES = [
        'ambiental_documento',
        'mapa_propriedade',
        'valor_imovel_vendas',
        // Achar o CPF de quem se procura é o produto, não uma pendência. `CertidaoBadge` lê
        // `status: "Positiva"` como irregularidade e carimbaria **Atenção em vermelho** sobre o
        // documento que o cliente pagou para descobrir — e, na ausência, pintaria "Regular" verde
        // sobre um nome que a origem simplesmente não achou. Quem conta é o chip de `CONTAGEM_LISTA`.
        'busca_cpf_por_nome',
        // Mesma razão: achar o titular de um contato é o produto, não uma pendência. Sem estarem
        // aqui, `status: "Positiva"` sairia carimbado **Atenção em vermelho** sobre o achado pago.
        'titular_telefone',
        'titular_email',
        'investigativa_cpf',
        'bcb_valores_receber',
        // 🔴 Óbito não é irregularidade. `CertidaoBadge` lê `status: "Positiva"` como pendência e
        // carimbaria **"Irregular" em vermelho** sobre o falecimento — e, na outra ponta, pintaria
        // "Regular" verde sobre "não consta óbito", que é a base revendida atestando que a pessoa
        // está viva. Ela não pode atestar isso. Sem badge é melhor que badge invertido.
        'garantia_safra',
        'obito',
        // Idem, e ainda somando o motivo do `vinculos_societarios`: parente e sociedade são
        // RELAÇÃO, não regularidade. Ter doze parentes não torna ninguém irregular.
        'obito_parentescos',
        // A BUSCA do assento: achar ONDE o registro está não é veredito de regularidade.
        // Ter registro de óbito não torna ninguém irregular.
        'obito_registro',
        // A CERTIDÃO, pela mesma razão das acima e mais uma: ela é um DOCUMENTO, não um
        // veredito. Não existe "certidão de óbito negativa" — ou o assento existe e sai a
        // certidão, ou não existe e o pedido volta como não localizado. Um badge
        // "Regular/Irregular" aqui inventaria um juízo que o cartório não emitiu.
        'certidao_obito',
        // Ter ou ter tido cargo público não é irregularidade de ninguém, e o achado ainda é indício.
        'pep_cgu',
        'participacao_societaria',
        // Cadastro em bureau (Quod): achar o cadastro é o produto, não irregularidade de ninguém.
        'cadastro_quod',
        // Renda: estimativa de capacidade, não irregularidade.
        'renda_presumida',
        // Ambientais estaduais: licença e processo ambiental são o estado NORMAL de quem opera
        // atividade regulada. Badge verde/vermelho aqui inverteria o sinal, como no `certidao_tcu`.
        'cetesb_licenciamento',
        'cetesb_areas_contaminadas',
        // IE "não habilitada" é situação cadastral, não irregularidade fiscal.
        'ccc_ie',
        'siam_processos',
        'geosampa_melhoramento_viario',
        'geosampa_tombamento',
        'geosampa_imovel_notificado',
        'geosampa_tca',
        'geosampa_vegetacao_significativa',
        'geosampa_areas_contaminadas',
        'geosampa_geotecnico',
        'geosampa_desapropriacao',
        'geosampa_metro_cptm',
        // Veículo por CPF: mesmo motivo do `participacao_societaria` logo acima. O `CertidaoBadge`
        // lê `status: "Positiva"` como pendência, então ACHAR os 3 carros do alvo — que é exatamente
        // o que o cliente pagou para descobrir — saía carimbado "Atenção" (lote 401). Patrimônio
        // encontrado não é irregularidade; sem badge é melhor que badge invertido.
        'historico_veicular',
        // Idem, e aqui a inversão seria ainda mais grosseira: `status: "Positiva"` significa
        // "o registro do veículo foi localizado". Carimbar "Atenção" sobre a resposta que o
        // cliente comprou transformaria o produto em alarme.
        'confirmacao_veicular',
        // 🔴 Marca, parcela rural e vínculo societário são ATIVO e RELAÇÃO, não regularidade.
        // Titular não é "regular" por não ter marca nem "irregular" por ter três — a pergunta que
        // a fonte responde é *tem ou não tem*. Sem estarem aqui o `CertidaoBadge` lia
        // `status: "Negativa"` como **"Regular" verde** e `status: "Positiva"` como
        // **"Irregular" vermelho**: o INPI carimbava de irregular justamente o titular cujas marcas
        // o cliente pagou para encontrar (resultado 1298 saía "Regular" por não ter nenhuma).
        // Mesma inversão já corrigida acima para veículo e participação societária.
        'inpi_marcas_titular',
        'sigef_parcelas',
        'sigef_detalhes_parcela',
        'vinculos_societarios',
    ];

    public static function inclui(?string $chave): bool
    {
        return $chave !== null && in_array($chave, self::CHAVES, true);
    }

    /**
     * O `status` cru destas fontes em português de gente: elas respondem *achei* / *não achei*.
     *
     * 🔴 Só faz sentido onde o dado NÃO está junto. No card da tela, "Positiva" vem seguida dos
     * endereços, telefones e parentes — o contexto traduz sozinho. No e-mail a linha é tudo o que
     * existe, e "Positiva" isolada é justamente a palavra que faz o leitor rápido entender
     * *certidão positiva = dívida*. Devolve `null` quando o status não é o par Positiva/Negativa,
     * para não inventar leitura sobre o que a origem escreveu.
     */
    public static function leitura(?string $status): ?string
    {
        $t = mb_strtolower(trim((string) $status));

        return match (true) {
            $t === 'positiva' => 'Encontrado',
            $t === 'negativa' => 'Nada encontrado',
            default => null,
        };
    }
}
