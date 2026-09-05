<?php

return [
    /*
    | Prévia visual do endereço cadastral no canvas de investigação: imagem de satélite do lote e
    | foto de fachada (Street View). Custo é NOSSO, não passa pelo SaldoService — o canvas está em
    | janela fechada (App\Support\BuscaBens::liberada) e o volume cabe no tier gratuito do Google.
    | Ao abrir o produto, revisar `teto_mensal_fotos` antes de qualquer coisa.
    */
    'ativo' => (bool) env('MAPAS_ATIVO', false),

    /*
    | 🔴 São DUAS chaves, e trocar uma pela outra não é detalhe de organização:
    |
    | - `chave_web` aparece no HTML (o browser é quem baixa a imagem). A trava dela é a restrição
    |   por HTTP referrer no console do Google (`https://oficialdata.com.br/*`) somada à assinatura
    |   de URL. Sem a restrição, qualquer um copia a chave da página e gasta a cota.
    | - `chave_servidor` nunca sai do backend e é restrita por IP da VPS. Existe porque o Geocoding
    |   API RECUSA chave com restrição de referrer ("API keys with referer restrictions cannot be
    |   used with this API") — não é escolha nossa, é regra do provedor.
    */
    'chave_web' => env('MAPAS_GOOGLE_KEY_WEB'),
    'chave_servidor' => env('MAPAS_GOOGLE_KEY_SERVIDOR'),

    /*
    | Segredo de assinatura de URL da Static/Street View (console → Maps Static API → URL signing
    | secret). O Google recusa requisições não assinadas acima de certo volume, e a assinatura
    | prende a URL aos parâmetros exatos — quem copiar a chave do HTML não consegue montar uma
    | requisição diferente da que servimos. O segredo em si NUNCA vai para o cliente: quem assina
    | é o Laravel, o browser recebe a URL pronta.
    */
    'segredo_assinatura' => env('MAPAS_GOOGLE_SIGNING_SECRET'),

    /*
    | Fachada (Street View). Endereço de MEI/EIRELI costuma ser residência, então isto tem um
    | interruptor próprio: desligar aqui deixa a prévia só com o satélite, sem tocar no resto.
    */
    'fachada_ativa' => (bool) env('MAPAS_FACHADA_ATIVA', true),

    /*
    | Tamanhos em pixels. `miniatura` vai no card do nó (mais larga que alta, o card é estreito);
    | `preview` abre no painel lateral. Preço do Google não varia por tamanho dentro do limite de
    | 640x640 da API gratuita — acima disso exige `scale` e conta como chamada premium.
    */
    'miniatura' => ['largura' => 272, 'altura' => 128],
    'preview' => ['largura' => 640, 'altura' => 320],

    /*
    | Zoom do satélite. 18 mostra o lote e os vizinhos imediatos; 19-20 corta contexto e 16 vira
    | mancha urbana sem utilidade para reconhecer o imóvel.
    */
    'zoom_satelite' => (int) env('MAPAS_ZOOM_SATELITE', 18),

    /*
    | Raio (metros) de busca do panorama de Street View a partir da coordenada. O geocode aponta
    | para o lote; a câmera passou pela rua. 50m cobre a testada sem pular para a esquina seguinte.
    */
    'raio_fachada_metros' => (int) env('MAPAS_RAIO_FACHADA_METROS', 50),

    /*
    | 🔴 Teto de gasto MENSAL, em R$. Quando o custo estimado do mês o atinge, a prévia para de
    | emitir imagem e o nó de localização volta a ser texto — freio de mão, não alarme.
    |
    | `0` desliga o freio: gasto sem limite. Enquanto `/app/investigacao` está em janela fechada
    | (só admin), o consumo real é de dezenas por mês e o teto é uma apólice barata; ao abrir o
    | produto ele passa a ser a única coisa entre uma tela popular e uma fatura surpresa.
    |
    | Editável em /app/admin/mapas sem deploy (grava em `comercial_parametros`).
    */
    'teto_mensal_reais' => (float) env('MAPAS_TETO_MENSAL_REAIS', 0),

    /*
    | Câmbio usado para converter o preço público do Google (em USD) para o que a tela mostra.
    | Não é cotação ao vivo de propósito: buscar câmbio para exibir estimativa acrescenta uma
    | dependência de rede a uma tela de leitura. Ajustar quando a moeda andar.
    */
    'cambio_usd_brl' => (float) env('MAPAS_CAMBIO_USD_BRL', 5.40),

    /*
    | Preço público e franquia mensal de cada API, por 1.000 unidades.
    |
    | ⚠️ **A franquia do Google é por API e por mês, e ele a aplica em CRÉDITO, não em contagem** —
    | a fatura real pode divergir. Estes números servem para a curva subir na tela antes de subir
    | no cartão; a autoridade é o console de faturamento.
    |
    | `usd_por_mil = 0` marca o que é gratuito de verdade: o metadado do Street View não tem
    | cobrança nem teto, e é contado só para explicar a curva dos outros.
    */
    'custos' => [
        'geocoding' => [
            'rotulo' => 'Geocodificação',
            'usd_por_mil' => (float) env('MAPAS_USD_GEOCODING', 5.0),
            'franquia_mensal' => (int) env('MAPAS_FRANQUIA_GEOCODING', 10000),
        ],
        'streetview-metadata' => [
            'rotulo' => 'Metadado Street View (grátis)',
            'usd_por_mil' => 0.0,
            'franquia_mensal' => 0,
        ],
        'staticmap' => [
            'rotulo' => 'Imagem de satélite',
            'usd_por_mil' => (float) env('MAPAS_USD_STATICMAP', 2.0),
            'franquia_mensal' => (int) env('MAPAS_FRANQUIA_STATICMAP', 10000),
        ],
        'streetview' => [
            'rotulo' => 'Foto de fachada',
            'usd_por_mil' => (float) env('MAPAS_USD_STREETVIEW', 7.0),
            'franquia_mensal' => (int) env('MAPAS_FRANQUIA_STREETVIEW', 10000),
        ],
    ],

    /*
    | Dias de cache. A coordenada é persistida em `participantes.latitude/longitude` e não expira
    | (endereço cadastral muda muito pouco). Este TTL vale para o metadado do Street View — se o
    | Google publicar uma captura mais recente, aparece dentro de um mês sem intervenção.
    */
    'cache_dias' => (int) env('MAPAS_CACHE_DIAS', 30),
];
