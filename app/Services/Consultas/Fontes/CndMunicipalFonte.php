<?php

namespace App\Services\Consultas\Fontes;

class CndMunicipalFonte extends FonteCertidaoInfoSimples implements \App\Services\Consultas\Contracts\FonteCoberturaAlvo, \App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem
{
    public function pronta(): bool
    {
        return self::revendaAtiva() ? parent::pronta() : $this->direta()::cobertura() !== [];
    }

    private static function revendaAtiva(): bool
    {
        return (bool) config('consultas.cnd_municipal.infosimples_ativo', true)
            && ! \App\Services\Consultas\PausaProvedor::ativa('infosimples');
    }

    public function chave(): string
    {
        return 'cnd_municipal';
    }

    /**
     * A cobertura é por MUNICÍPIO, e o município do alvo já está na mão muito antes do débito —
     * então a etapa 3 pode dizer "Maceió/AL não entra" em vez de o usuário descobrir na célula
     * vazia do resultado (lote 517). Ver `FonteCoberturaAlvo`.
     *
     * ⚠️ Só afirma o "não" quando os DOIS caminhos já se pronunciaram: o provedor (`resolverSlug`)
     * e a integração direta na prefeitura. Município sem cidade/UF conhecida devolve `null` — não
     * saber não é motivo para tirar a fonte da venda.
     */
    public function foraDeCobertura(array $alvo): ?string
    {
        $cidade = trim((string) ($alvo['municipio'] ?? ''));
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        // Sem cidade/UF a resposta honesta é "ainda não sei": o cadastro grátis roda antes da CND
        // dentro do lote e é ele quem preenche os dois. Avisar aqui seria alarme falso.
        if ($cidade === '' || $uf === '') {
            return null;
        }

        if ($this->direta()->aplicavelPara($alvo) || $this->resolverSlug($alvo) !== null) {
            return null;
        }

        // 🔴 Não repete `motivoIndisponivel()`: aquele texto é laudo do que JÁ aconteceu, este é
        // conselho de compra. Diz o que sobra — as outras esferas continuam cobrindo o alvo.
        return "A CND Municipal ainda não cobre {$cidade}/{$uf}: nem o provedor atende esta "
            .'prefeitura nem temos integração direta com ela. A consulta não roda e não é cobrada '
            .', as CNDs Federal e Estadual seguem valendo para este contribuinte.';
    }

    public function slug(): string
    {
        return ''; // dinâmico por UF/cidade — ver slugPara()
    }

    /**
     * PF entra pelo gate de env (`advocacia.fontes_pf_liberadas`), como em `cnd_federal`/`cndt`:
     * quem decide se a fonte é VENDIDA para pessoa física é produto, não a classe. A cobertura
     * fina — quais municípios de fato aceitam CPF — vive em `aplicavelPara()`, por slug.
     */
    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnd_municipal', 0.40);
    }

    public function slugPara(array $alvo): string
    {
        return $this->resolverSlug($alvo) ?? '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        // 🔴 Município atendido pelo caminho DIRETO (integração própria na prefeitura) é aplicável
        // aqui, mesmo sem slug no provedor: para quem compra existe UMA CND Municipal, e é o
        // `ProcessarConsultaJob` que troca a instância pela `CndMunicipalDiretaFonte` antes de
        // executar. Sem esta linha o card anunciaria Piumhi na cobertura e o job pularia a fonte
        // como indisponível — tela vende, worker não entrega.
        if ($this->direta()->aplicavelPara($alvo)) {
            return true;
        }

        // Cobertura InfoSimples por município é parcial — só aplica quando há slug mapeado
        // para a (UF, cidade) do alvo. A cidade vem do cadastro (minhareceita).
        $slug = $this->resolverSlug($alvo);
        if ($slug === null) {
            return false;
        }

        // Alvo PF: só nos municípios cujo endpoint tem `cpf` no contrato colado. Nos demais o
        // param seria recusado com 606/607 — ambos BILLABLE —, então a fonte se cala em vez de
        // queimar chamada fadada. Ver `consultas.cnd_municipal.slugs_pf`.
        if (static::ehPf($alvo) && ! static::slugAceitaPf($slug)) {
            return false;
        }

        // Município que EXIGE inscrição municipal e não a temos → não consulta (evita o 606
        // billable, cobrado por consulta fadada). O job resolve a IM ANTES desta checagem, então
        // aqui `$alvo['inscricao_municipal']` já reflete perfil/cross-cadastro/XML.
        if ($this->requerIm($alvo) && $this->imDoAlvo($alvo) === '') {
            return false;
        }

        // Prefeitura que exige o REQUERENTE (São Bernardo): sem os quatro dados do dono da conta,
        // a chamada seria 606 cobrado. `SolicitanteConta` os injeta no job.
        if (static::requerRequerente($slug) && $this->requerenteFaltando($alvo) !== []) {
            return false;
        }

        return true;
    }

    /**
     * Dado que o USUÁRIO pode informar na tela para a fonte rodar — hoje só a inscrição
     * municipal, nas prefeituras que a exigem. Null = nada a pedir (ou falta algo que não é do
     * alvo, como o CPF do requerente, que se corrige no perfil da conta).
     *
     * @return array{campo:string, rotulo:string, ajuda:string}|null
     */
    public function entradaPendente(array $alvo): ?array
    {
        if ($this->resolverSlug($alvo) === null || ! $this->requerIm($alvo) || $this->imDoAlvo($alvo) !== '') {
            return null;
        }

        $cidade = trim((string) ($alvo['municipio'] ?? ''));

        return [
            'campo' => 'inscricao_municipal',
            'rotulo' => 'Inscrição municipal',
            'ajuda' => "A prefeitura de {$cidade} só emite a CND com a inscrição municipal da empresa. "
                .'Informe o número para continuar a consulta; ele fica salvo no cadastro.',
        ];
    }

    /** Endpoint que exige `requerente_*` (config `cnd_municipal.requer_requerente`). */
    public static function requerRequerente(string $slug): bool
    {
        return in_array($slug, (array) config('consultas.cnd_municipal.requer_requerente', []), true);
    }

    /**
     * Dados do requerente (dono da conta) que faltam, por rótulo legível.
     *
     * @return list<string>
     */
    private function requerenteFaltando(array $alvo): array
    {
        $campos = [
            'cpf_solicitante' => 'CPF',
            'nome_solicitante' => 'nome',
            'email_solicitante' => 'e-mail',
            'telefone_solicitante' => 'telefone',
        ];

        return array_values(array_filter(
            $campos,
            fn ($_, $chave) => trim((string) ($alvo[$chave] ?? '')) === '',
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * O outro caminho de execução da MESMA fonte comercial. Instanciado direto (sem container)
     * porque não tem dependência nenhuma e é consultado dentro de `aplicavelPara()`, que roda por
     * alvo em lote — resolver pelo container a cada chamada custaria mais que o objeto.
     */
    private function direta(): \App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte
    {
        static $direta = null;

        return $direta ??= new \App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $cidade = trim((string) ($alvo['municipio'] ?? ''));
        $uf = strtoupper((string) ($alvo['uf'] ?? ''));

        if ($cidade === '' || $uf === '') {
            return 'CND Municipal não consultada: município/UF do contribuinte não identificado.';
        }

        if ($this->requerIm($alvo) && $this->imDoAlvo($alvo) === '') {
            return "CND Municipal de {$cidade}/{$uf} exige inscrição municipal. "
                .'Informe a inscrição municipal para continuar a consulta.';
        }

        $slugRequerente = $this->resolverSlug($alvo);
        if ($slugRequerente !== null && static::requerRequerente($slugRequerente)
            && ($faltam = $this->requerenteFaltando($alvo)) !== []) {
            return "CND Municipal de {$cidade}/{$uf} exige os dados de quem pede a certidão. "
                .'Complete no seu perfil: '.implode(', ', $faltam).'.';
        }

        $slug = $this->resolverSlug($alvo);
        if ($slug !== null && static::ehPf($alvo) && ! static::slugAceitaPf($slug)) {
            return "CND Municipal de {$cidade}/{$uf} ainda não foi verificada para CPF. "
                .'A prefeitura é atendida para CNPJ; a emissão por pessoa física depende de '
                .'confirmar o contrato do município junto ao provedor.';
        }

        return "CND Municipal não disponível para {$cidade}/{$uf} no provedor.";
    }

    /**
     * `conseguiu_emitir_certidao_negativa: false` NÃO é sinônimo de "tem débito".
     *
     * Smoke pago em 2026-08-22 na CTM paulistana: a prefeitura devolveu `false` com a mensagem
     * "Não é possível emitir uma nova certidão mobiliária pois existe uma solicitação de análise
     * de débitos aberta" — recusa de EMISSÃO, não apontamento. Traduzir isso como `Positiva`
     * acusa de irregular um contribuinte que pode estar limpo, na tela e no alerta.
     *
     * Mesma armadilha já documentada para `pref/sp/sao-paulo/iptu` no contrato do provedor: na
     * dúvida, INDETERMINADO. Quando a mensagem cita débito/pendência de verdade, o veredito
     * negativo continua valendo.
     */
    private function statusMunicipal(array $data): ?string
    {
        $status = $this->statusCertidao($data);

        if ($status !== 'Positiva' || ! array_key_exists('conseguiu_emitir_certidao_negativa', $data)) {
            return $status;
        }

        $mensagem = mb_strtolower(trim((string) ($data['mensagem'] ?? '')));
        if ($mensagem === '') {
            return $status;
        }

        // A origem afirma o débito → Positiva de verdade (a frase de débito vence a de recusa,
        // porque "não foi possível emitir a NEGATIVA porque constam débitos" tem as duas).
        foreach (['consta débito', 'constam débitos', 'possui débito', 'existem débitos', 'em aberto', 'inscrição em dívida ativa'] as $agulha) {
            if (str_contains($mensagem, $agulha)) {
                return $status;
            }
        }

        // A origem recusou a EMISSÃO por estado do cadastro/processo, não por apontamento.
        foreach (['não é possível emitir', 'nao e possivel emitir', 'solicitação de análise', 'análise de débitos aberta', 'indisponível', 'tente novamente', 'em processamento'] as $agulha) {
            if (str_contains($mensagem, $agulha)) {
                return 'INDETERMINADO';
            }
        }

        return $status;
    }

    private static function ehPf(array $alvo): bool
    {
        return strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF';
    }

    /** Município cujo endpoint tem `cpf` no contrato colado do painel (config `slugs_pf`). */
    public static function slugAceitaPf(string $slug): bool
    {
        return in_array($slug, (array) config('consultas.cnd_municipal.slugs_pf', []), true);
    }

    /** Município cujo endpoint InfoSimples exige `inscricao_municipal` de entrada (config). */
    private function requerIm(array $alvo): bool
    {
        $uf = strtolower(trim((string) ($alvo['uf'] ?? '')));
        $cidade = static::normalizarCidade((string) ($alvo['municipio'] ?? ''));

        if ($uf === '' || $cidade === '') {
            return false;
        }

        return in_array($uf.':'.$cidade, (array) config('consultas.cnd_municipal.requer_im', []), true);
    }

    private function imDoAlvo(array $alvo): string
    {
        return trim((string) ($alvo['inscricao_municipal'] ?? ''));
    }

    public function params(array $alvo): array
    {
        // UF/cidade já estão na URL (slug); o provider só precisa do CNPJ.
        $params = parent::params($alvo) + [
            'uf' => strtoupper((string) ($alvo['uf'] ?? '')),
            'municipio' => (string) ($alvo['municipio'] ?? ''),
        ];

        // Manda `inscricao_municipal` APENAS aos municípios que exigem (config `requer_im`). Nos
        // demais a consulta roda por CNPJ; mandar o param extra arriscaria 607 (param inválido) e
        // quebraria município que hoje funciona. O NÚMERO é resolvido 1x e injetado no alvo pelo
        // ProcessarConsultaJob (InscricaoMunicipalResolver) — aqui só repassamos.
        $im = $this->imDoAlvo($alvo);
        $slug = (string) $this->resolverSlug($alvo);
        if ($im !== '' && $this->requerIm($alvo)) {
            // O nome do param varia por prefeitura (`inscricao` em São Bernardo) — config `param_im`.
            $nomeIm = (string) (config('consultas.cnd_municipal.param_im', [])[$slug] ?? 'inscricao_municipal');
            $params[$nomeIm] = $im;
        }

        if ($slug !== '' && static::requerRequerente($slug)) {
            $params['requerente_cpf'] = (string) ($alvo['cpf_solicitante'] ?? '');
            $params['requerente_nome'] = (string) ($alvo['nome_solicitante'] ?? '');
            $params['requerente_email'] = (string) ($alvo['email_solicitante'] ?? '');
            $params['requerente_telefone'] = (string) ($alvo['telefone_solicitante'] ?? '');
        }

        return $params;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // SAFETY-NET p/ code 606 ("parâmetros obrigatórios não enviados"): município que exige
        // `inscricao_municipal` mas ainda NÃO está no mapa `requer_im` (a gate do aplicavelPara já
        // pula os conhecidos sem IM, sem chamar). Se um desconhecido escapar e o provedor rejeitar
        // com 606, degrada p/ INDISPONIVEL em vez do erro vermelho de `_fontes_erro`. Estorno
        // intacto (status segue 'fatal' → ehFalhaEstornavel), então o cliente não paga a falha.
        // Ao ver 606 recorrente de um município, adicioná-lo a config `cnd_municipal.requer_im`.
        if ((int) ($raw['code'] ?? 0) === 606) {
            return $this->blocoIndisponivel([
                '_motivo' => 'CND Municipal indisponível: esta prefeitura exige dados que a consulta '
                    .'não enviou (inscrição municipal ou dados de quem pede a certidão).',
            ]);
        }

        return parent::normalizar($raw, $status);
    }

    protected function mapearSucesso(array $data): array
    {
        // Cada prefeitura InfoSimples tem seu próprio schema no data[0] — os campos
        // equivalentes vêm com nomes diferentes por município. Coalescer os dialetos
        // conhecidos (ex: emissao_data/data_emissao, numero_certidao/codigo_controle_certidao,
        // validade_data/data_validade).
        $endereco = is_array($data['endereco'] ?? null) ? $data['endereco'] : [];

        return [
            'uf' => $data['uf'] ?? ($endereco['uf'] ?? null),
            'municipio' => $data['municipio'] ?? ($data['cidade'] ?? ($endereco['cidade'] ?? null)),
            // A resposta da CND costuma trazer a inscrição municipal do contribuinte. Expomos
            // pra o job colher e gravar no perfil (grátis — sem chamada extra). Reusada depois
            // via cross-cadastro e pelas prefeituras que EXIGEM a IM de entrada.
            // SÓ chaves inequívocas de IM — nada de fallback genérico (`inscricao` poderia ser
            // inscrição estadual/protocolo e envenenaria o perfil, propagando via cross-cadastro).
            'inscricao_municipal' => $data['inscricao_municipal']
                ?? ($data['normalizado_inscricao_municipal'] ?? null),
            'status' => $this->statusMunicipal($data),
            // `codigo_controle` (sem sufixo) é o dialeto de Ribeirão Preto/SP — sem ele o número
            // da certidão paulista ficava null no bloco. Contrato colado do painel em 2026-08-20.
            'certidao_codigo' => $data['certidao_codigo']
                ?? ($data['numero_certidao']
                    ?? ($data['codigo_controle_certidao'] ?? ($data['codigo_controle'] ?? null))),
            'emissao_data' => $data['emissao_data']
                ?? ($data['data_emissao'] ?? ($data['normalizado_datahora_emissao'] ?? null)),
            // `data_validade` é o dialeto de Belo Horizonte/MG. Sem ele a validade caía null e,
            // como `cnd_municipal` NÃO tem regra em `config('certidoes.validade_default_dias')`,
            // o `CertidaoRegistro` gravava a certidão sem `valida_ate` — ou seja, fora dos
            // alertas de vencimento. Contrato colado do painel em 2026-08-20.
            // ⚠️ Ribeirão Preto não publica validade nenhuma: null lá é legítimo, não é bug.
            'data_validade' => $data['validade_data']
                ?? ($data['data_validade'] ?? ($data['validade'] ?? null)),
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'mensagem' => $data['mensagem'] ?? null,
        ];
    }

    private function resolverSlug(array $alvo): ?string
    {
        $uf = strtolower(trim((string) ($alvo['uf'] ?? '')));
        $cidade = static::normalizarCidade((string) ($alvo['municipio'] ?? ''));

        if ($uf === '' || $cidade === '') {
            return null;
        }

        if (! self::revendaAtiva()) {
            return null;
        }
        $slug = config('consultas.cnd_municipal.slugs')[$uf.':'.$cidade] ?? null;

        // Endpoint mapeado mas fora do ar na origem → trata como sem cobertura: INDISPONIVEL sem
        // cobrar, em vez de queimar uma chamada que vai falhar. Ver `slugs_indisponiveis`.
        return $slug !== null && ! static::foraDoAr($slug) ? $slug : null;
    }

    /** Slug municipal temporariamente fora do ar na origem (config, env-overridável). */
    public static function foraDoAr(string $slug): bool
    {
        return in_array($slug, (array) config('consultas.cnd_municipal.slugs_indisponiveis', []), true);
    }

    /**
     * Cobertura municipal para exibição ao usuário: UF => lista de cidades, com o estado de cada
     * uma. Deduplica pelo SLUG (o mapa tem aliases — `rj:rio-janeiro` e `rj:rio-de-janeiro`
     * apontam pro mesmo endpoint) e prefere o rótulo mais longo, que é o nome por extenso
     * ("São Bernardo do Campo" em vez de "sao-bernardo").
     *
     * TRÊS estados, porque "está no mapa" não significa "sai a certidão":
     *  - `disponivel`  → consulta roda normalmente;
     *  - `fora_do_ar`  → origem pausada/indisponível (config `slugs_indisponiveis`);
     *  - `requer_im`   → a prefeitura exige inscrição municipal de entrada (ex.: Ribeirão Preto);
     *                    sem a IM no cadastro a fonte devolve INDISPONIVEL sem cobrar.
     *
     * @return array<string, list<array{cidade: string, disponivel: bool, estado: string}>>
     */
    public static function coberturaPorUf(): array
    {
        if (! self::revendaAtiva()) {
            return [];
        }
        $porSlug = [];

        foreach ((array) config('consultas.cnd_municipal.slugs', []) as $chave => $slug) {
            [$uf, $cidade] = array_pad(explode(':', (string) $chave, 2), 2, '');

            if ($uf === '' || $cidade === '') {
                continue;
            }

            $atual = $porSlug[$slug]['cidade'] ?? '';
            if (strlen($cidade) <= strlen($atual)) {
                continue;
            }

            $foraDoAr = static::foraDoAr((string) $slug);
            $exigeIm = in_array(strtolower($uf).':'.$cidade, (array) config('consultas.cnd_municipal.requer_im', []), true);

            $porSlug[$slug] = [
                'uf' => strtoupper($uf),
                'cidade' => $cidade,
                'disponivel' => ! $foraDoAr && ! $exigeIm,
                'estado' => $foraDoAr ? 'fora_do_ar' : ($exigeIm ? 'requer_im' : 'disponivel'),
                // O slug e o gate de CPF viajam com o município porque a cobertura de PF é OUTRA:
                // só 3 dos 72 endpoints têm `cpf` no contrato colado. Sem este campo o painel
                // anunciaria para pessoa física uma lista que `aplicavelPara()` recusa quase
                // inteira — o falso "nada consta" com o sinal trocado, na hora da compra.
                'slug' => (string) $slug,
                'pf' => static::slugAceitaPf((string) $slug),
            ];
        }

        $porUf = [];
        foreach ($porSlug as $item) {
            $porUf[$item['uf']][] = [
                'cidade' => static::rotuloCidade($item['cidade']),
                'disponivel' => $item['disponivel'],
                'estado' => $item['estado'],
                'slug' => $item['slug'],
                'pf' => $item['pf'],
            ];
        }

        ksort($porUf);
        foreach ($porUf as &$cidades) {
            usort($cidades, fn ($a, $b) => strcmp($a['cidade'], $b['cidade']));
        }

        return $porUf;
    }

    /** `sao-bernardo-do-campo` → `São Bernardo do Campo`. Acento vem do mapa de exceções. */
    private static function rotuloCidade(string $slugCidade): string
    {
        static $acentos = [
            'anapolis' => 'Anápolis', 'aparecida-de-goiania' => 'Aparecida de Goiânia',
            'araujos' => 'Araújos', 'balneario-camboriu' => 'Balneário Camboriú',
            'camacari' => 'Camaçari', 'catalao' => 'Catalão', 'chapadao-do-sul' => 'Chapadão do Sul',
            'cuiaba' => 'Cuiabá', 'divinopolis' => 'Divinópolis', 'firminopolis' => 'Firminópolis',
            'florianopolis' => 'Florianópolis', 'francisco-beltrao' => 'Francisco Beltrão',
            'goiania' => 'Goiânia', 'hortolandia' => 'Hortolândia', 'ilheus' => 'Ilhéus',
            'itajai' => 'Itajaí', 'itauna' => 'Itaúna', 'janauba' => 'Janaúba', 'jatai' => 'Jataí',
            'macapa' => 'Macapá', 'mairipora' => 'Mairiporã', 'maringa' => 'Maringá',
            'montes-claros' => 'Montes Claros', 'navirai' => 'Naviraí',
            'para-de-minas' => 'Pará de Minas', 'ribeirao-preto' => 'Ribeirão Preto',
            'rondonopolis' => 'Rondonópolis', 'santa-vitoria' => 'Santa Vitória',
            'sao-bernardo-do-campo' => 'São Bernardo do Campo', 'sao-carlos' => 'São Carlos',
            'sao-paulo' => 'São Paulo',
            'sao-luis' => 'São Luís', 'tres-coroas' => 'Três Coroas',
            'uberlandia' => 'Uberlândia', 'uruacu' => 'Uruaçu',
        ];

        if (isset($acentos[$slugCidade])) {
            return $acentos[$slugCidade];
        }

        $minusculas = ['de', 'do', 'da', 'dos', 'das', 'e'];

        return implode(' ', array_map(
            fn ($p, $i) => $i > 0 && in_array($p, $minusculas, true) ? $p : mb_convert_case($p, MB_CASE_TITLE, 'UTF-8'),
            $partes = explode('-', $slugCidade),
            array_keys($partes),
        ));
    }
}
