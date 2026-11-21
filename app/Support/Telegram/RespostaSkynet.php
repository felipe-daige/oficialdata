<?php

namespace App\Support\Telegram;

/**
 * Leitor das respostas do `@Skynet07Robot` — texto de chat virando estrutura.
 *
 * O bot responde em texto formatado para humano, não em JSON: `• CHAVE: valor` para escalar, e
 * `• CHAVE:` seguido de linhas soltas para lista. Medido contra resposta REAL em 2026-08-26; as
 * amostras viraram fixture (`tests/Fixtures/Skynet/`) justamente para o parser poder mudar sem
 * gastar consulta do plano para reconferir.
 *
 * 🔴 **`SEM INFORMAÇÃO` vira `null`, nunca string.** É o sentinela de vazio do bot, e deixá-lo
 * passar cru faria a tela desenhar "SEM INFORMAÇÃO" como se fosse um endereço, e o banco guardar
 * um telefone que não existe.
 *
 * 🔴 **Formato de origem que pode mudar sem aviso.** É bot de terceiro, não contrato: campo novo
 * é ignorado em silêncio (não quebra), campo que sumiu vira `null`. Nada aqui explode por causa de
 * uma linha inesperada — resposta parcial vale mais que exceção, porque a consulta já foi paga.
 */
final class RespostaSkynet
{
    private const VAZIO = 'SEM INFORMAÇÃO';

    /**
     * O SEGUNDO sentinela de vazio do bot — medido em 2026-11-06, numa ficha real.
     *
     * A base agregada por baixo escreve `NULL` literal onde não tem o campo, e isso convive
     * com o `SEM INFORMAÇÃO` na MESMA resposta: `• RG: NULL` e `• PROFISSÃO: SEM INFORMAÇÃO`.
     * Deixá-lo passar cru fazia a tela e o PDF arquivado afirmarem "NULL" como se fosse
     * bairro, RG ou operadora.
     */
    private const NULO = 'NULL';

    /**
     * Vocabulário de cada comando: as chaves que só existem numa resposta DE VERDADE.
     *
     * @var array<string, list<string>>
     */
    private const VOCABULARIO = [
        '/cpf3' => [
            'CPF', 'NOME', 'NASCIMENTO', 'IDADE', 'SEXO', 'MÃE', 'PAI', 'RG', 'PIS',
            'TÍTULO ELEITORAL', 'NACIONALIDADE', 'ESCOLARIDADE', 'ESTADO CIVIL', 'PROFISSÃO',
            'RENDA PRESUMIDA', 'STATUS RECEITA FEDERAL', 'E-MAILS', 'ENDEREÇOS',
            'TELEFONES PROPRIETÁRIO', 'TELEFONES COMERCIAIS', 'TELEFONES REFERENCIAIS',
            'POSSÍVEIS PARENTES', 'PARTICIPAÇÃO SOCIETÁRIA',
        ],
        '/nome' => ['RESULTADO', 'NOME', 'CPF', 'SEXO', 'NASCIMENTO'],
        // ⚠️ `/email` tem a MESMA forma do `/nome` — `RESULTADO: N` e um bloco por pessoa — mas
        // escreve `CPF/CNPJ` onde o `/nome` escreve `CPF`. Copiar o vocabulário do irmão faria
        // toda resposta de e-mail achar UMA chave só (`NOME`) e cair no portão como "não
        // respondi": paga, não faturada e sem resultado. Medido em 2026-08-27.
        '/email' => ['RESULTADO', 'NOME', 'CPF/CNPJ', 'SEXO', 'NASCIMENTO'],
        // Registro ÚNICO, e com endereço — não tem `RESULTADO` nenhum. Medido em 2026-08-27.
        '/telefone' => [
            'TELEFONE', 'NOME', 'CPF/CNPJ', 'LOGRADOURO', 'NÚMERO', 'COMPLEMENTO', 'BAIRRO',
            'CIDADE', 'ESTADO', 'CEP',
        ],
        '/placa' => [
            'PLACA', 'SITUAÇÃO', 'MARCA/MODELO', 'CHASSI', 'RENAVAM', 'COR', 'MUNICIPIO',
            'ESTADO', 'ANO - FABRICAÇÃO', 'ANO - MODELO', 'TIPO DE VEICULO', 'ESPECIE',
            'EMISSÃO ULTIMO CRV', 'ULTIMA ATUALIZAÇÃO', 'CPF/CNPJ', 'NOME',
        ],
    ];

    /**
     * A MENSALIDADE do bot venceu — o aviso que o próprio bot manda no lugar da ficha.
     *
     * Ele responde em texto de chat, então este aviso tem exatamente a mesma cara de um resultado
     * e nenhuma cara de erro. Ver {@see \App\Services\Provedores\MensalidadeProvedorService}, que é
     * quem tira as fontes do ar e avisa a operação.
     */
    public static function planoExpirado(string $texto): bool
    {
        // Medido no lote 629 (2026-09-13), com a mensalidade do bot vencida:
        // "Seu plano expirou. Por favor, renove o seu plano para continuar utilizando os nossos serviços."
        //
        // 🔴 É o aviso mais caro que este bot dá, e ele não vem como erro: vem como texto de chat,
        // igual a qualquer ficha. Sem reconhecê-lo, TODA busca do bot caía em "fora do formato" —
        // estornada uma a uma, com a tela dizendo "tente de novo em alguns minutos" sobre algo que
        // só volta quando alguém PAGA. Ninguém era avisado, e a plataforma seguia oferecendo as
        // cinco fontes.
        //
        // Sem acento também, pelo mesmo motivo do `naoEncontrado()`: o bot já trocou grafia entre
        // medições, e a diferença entre `EXPIROU` e `EXPIROU` acentuado não pode decidir se a
        // operação fica sabendo que a origem parou.
        return (bool) preg_match(
            '/(plano\s+(expirou|venceu|est(?:á|a)\s+(expirado|vencido))|renov(?:e|ar)\s+(o\s+)?seu\s+plano|assinatura\s+(expirou|venceu))/ui',
            $texto,
        );
    }

    /**
     * O bot pediu VERIFICAÇÃO HUMANA (captcha anti-flood) no lugar da ficha.
     *
     * Medido em 13/11/2026, depois de 10 perguntas em 56 s (dentro do teto da ponte, que é 10/min):
     * - "⚠️ Muitas consultas em pouco tempo. Resolva o captcha para continuar." (+ botões numéricos
     *   e "🔄 Trocar captcha");
     * - "⏳ Verificação pendente. Faça uma consulta novamente em cerca de 2 minutos para receber um
     *   novo captcha." (sem botões: o desafio anterior expirou);
     * - "🔐 Verificação pendente. Resolva o captcha para continuar." (+ botões).
     *
     * 🔴 Fala da NOSSA conta, não do alvo — igual ao {@see planoExpirado()}. Cada pergunta nova só
     * renova o desafio, e quem resolve é gente no app do Telegram. Ver
     * {@see \App\Services\Telegram\VerificacaoSkynet}, que trava, avisa e libera.
     */
    public static function verificacaoPendente(string $texto): bool
    {
        return (bool) preg_match(
            '/(captcha|verifica(?:ç|c)(?:ã|a)o\s+pendente|muitas\s+consultas\s+em\s+pouco\s+tempo)/ui',
            $texto,
        );
    }

    /** Captcha no lugar da resposta de `$comando`. Texto com cara de ficha do comando nunca trava. */
    public static function pediuVerificacao(string $comando, string $texto): bool
    {
        return self::verificacaoPendente($texto)
            && (! isset(self::VOCABULARIO[$comando]) || ! self::reconhecida($comando, $texto));
    }

    /**
     * A origem respondeu, e a resposta é o "não achei" DELA.
     *
     * 🔴 O ramo negativo do `/email` nunca havia sido medido, e a falta dele custava duas vezes:
     * a resposta ("⚠️ E-MAIL NÃO ENCONTRADO!") não traz par `CHAVE: valor` nenhum, então
     * {@see reconhecida()} a lia como "não respondi" e a consulta virava `retry` — estornada para
     * o cliente, consumida do plano do outro lado e, na tela, um card cinza dizendo "A consulta
     * não pôde ser concluída" sobre uma busca que foi concluída. Medido em 2026-09-03 nos lotes
     * 507 e 520: 3 das 4 chamadas de `/email` da história eram este texto.
     *
     * A âncora é a frase inteira, não o `⚠️`: o mesmo emoji abre aviso de limite de plano e de
     * flood, e confundir os dois é justamente o que o portão do `reconhecida()` existe para
     * impedir. "Não encontrado" é resposta final; "limite atingido" é a origem nunca ter olhado.
     */
    public static function naoEncontrado(string $texto): bool
    {
        // Sem acento também: o bot já trocou a grafia de campos entre medições, e a diferença
        // entre `NÃO` e `NAO` não pode decidir se o cliente vê resultado ou erro.
        return (bool) preg_match('/N(?:Ã|A)O\s+ENCONTRAD[OA]/ui', $texto);
    }

    /**
     * A resposta tem a CARA de uma resposta deste comando?
     *
     * 🔴 Existe para separar "não achei" de "não respondi". Sem ela, todo texto que não é ficha —
     * limite do plano estourado, sessão recusada, aviso de flood, mudança de formato — era lido
     * como alvo sem ficha: o cliente pagava e o acervo gravava **nada consta** sobre alguém que a
     * origem nunca chegou a consultar. Num quadro que decide penhora, negativa falsa é pior que
     * erro, porque o erro pelo menos aparece.
     *
     * Duas chaves, não uma: um aviso solto pode conter `CPF:` no meio da frase, uma ficha nunca
     * tem menos que isso. O cabeçalho do bot não serve de âncora — ele vem em caixa-alta
     * matemática Unicode, que muda de fonte sem avisar.
     *
     * ⚠️ O "não encontrado" legítimo do `/cpf3` ainda não foi medido. Enquanto não for, ele cai
     * aqui e vira consulta NÃO faturada: quem come o risco somos nós, que é onde ele deve ficar.
     * O do `/nome` já é conhecido e passa, porque traz `RESULTADO`.
     */
    public static function reconhecida(string $comando, string $texto): bool
    {
        $vocabulario = self::VOCABULARIO[$comando] ?? null;

        if ($vocabulario === null) {
            return trim($texto) !== '';
        }

        $achadas = [];

        foreach (self::linhas($texto) as $linha) {
            [$chave] = self::parDaLinha($linha) ?? [null];

            if ($chave !== null && in_array($chave, $vocabulario, true)) {
                $achadas[$chave] = true;
            }
        }

        return count($achadas) >= 2;
    }

    /**
     * Candidatos de `/nome`: a busca devolve `• RESULTADO: N` e um bloco por pessoa.
     *
     * @return array{total: int, candidatos: list<array{nome: ?string, cpf: ?string, sexo: ?string, nascimento: ?string}>}
     */
    public static function nome(string $texto): array
    {
        return self::candidatos($texto, 'CPF');
    }

    /**
     * Titulares de `/email`. MESMA forma do `/nome` — `• RESULTADO: N` e um bloco por pessoa —,
     * medida em 2026-08-27 nos dois caminhos (1 e 2 resultados).
     *
     * 🔴 A única diferença é a grafia da chave do documento: `CPF/CNPJ` aqui, `CPF` lá. Não é
     * detalhe cosmético — `parDaLinha()` casa a chave INTEIRA, então reusar `nome()` devolveria
     * candidatos com `cpf => null`, e a fonte, que descarta candidato sem documento, gravaria
     * "nada consta" sobre uma busca que achou duas pessoas.
     *
     * ⚠️ **E-mail é o indício mais fraco dos quatro comandos.** O smoke de 2026-08-27 devolveu, para
     * um endereço pessoal conhecido, uma pessoa que não é o titular. A base liga endereço a cadastro
     * por caminhos que ela não declara (formulário preenchido por terceiro, e-mail reaproveitado,
     * dado antigo). Quem consome isto trata como pista a conferir, nunca como identificação.
     *
     * @return array{total: int, candidatos: list<array{nome: ?string, cpf: ?string, sexo: ?string, nascimento: ?string}>}
     */
    public static function email(string $texto): array
    {
        return self::candidatos($texto, 'CPF/CNPJ');
    }

    /**
     * O laço compartilhado por `/nome` e `/email`: `• RESULTADO: N` + um bloco por pessoa.
     *
     * @param  string  $chaveDocumento  a grafia EXATA da chave do documento naquele comando.
     * @return array{total: int, candidatos: list<array{nome: ?string, cpf: ?string, sexo: ?string, nascimento: ?string}>}
     */
    private static function candidatos(string $texto, string $chaveDocumento): array
    {
        $candidatos = [];
        $atual = null;
        $maiorIndice = 0;

        foreach (self::linhas($texto) as $linha) {
            [$chave, $valor] = self::parDaLinha($linha) ?? [null, null];

            if ($chave === null) {
                continue;
            }

            // Em resposta múltipla o bot repete `RESULTADO: 1`, `RESULTADO: 2`... antes de cada
            // bloco. Não é um total no cabeçalho: o maior índice é o total efetivamente impresso.
            if ($chave === 'RESULTADO') {
                $maiorIndice = max($maiorIndice, (int) $valor);

                continue;
            }

            // Cada `NOME` abre uma pessoa nova: é o primeiro campo de cada bloco.
            if ($chave === 'NOME') {
                if ($atual !== null) {
                    $candidatos[] = $atual;
                }

                $atual = ['nome' => $valor, 'cpf' => null, 'sexo' => null, 'nascimento' => null];

                continue;
            }

            if ($atual === null) {
                continue;
            }

            match ($chave) {
                $chaveDocumento => $atual['cpf'] = self::digitos($valor),
                'SEXO' => $atual['sexo'] = $valor,
                'NASCIMENTO' => $atual['nascimento'] = $valor,
                default => null,
            };
        }

        if ($atual !== null) {
            $candidatos[] = $atual;
        }

        // `RESULTADO` é o total que o BOT diz ter achado; pode ser maior que o que ele imprimiu.
        // Guardar os dois separados deixa a tela dizer "5 encontrados, 3 exibidos" em vez de mentir.
        return [
            'total' => max($maiorIndice, count($candidatos)),
            'candidatos' => array_values(array_filter($candidatos, fn ($c) => $c['cpf'] !== null)),
        ];
    }

    /**
     * Titular de `/telefone` — MEDIDO em 2026-08-27 (fixture `telefone.txt`).
     *
     * 🔴 **Não tem `RESULTADO` e não é lista.** Diferente de `/nome` e `/email`, a resposta é UM
     * registro: um titular e um endereço. Tratá-la como lista devolveria sempre um candidato só e
     * jogaria fora o endereço, que é justamente o que este comando tem e os outros três não.
     *
     * 🔴 **O endereço é o produto, e é por isso que ele sai inteiro.** Numa execução o que se
     * procura é onde citar, onde penhorar e onde oficiar — um titular sem endereço responde metade
     * da pergunta. `SEM INFORMAÇÃO` já vira `null` em `limpar()`, então complemento vazio não
     * desenha linha em branco na tela.
     *
     * ⚠️ **`USUÁRIO` é o rodapé do bot com o nome da NOSSA conta**, não um dado do titular — fica
     * de fora, como no `/placa`. E `parDaLinha()` recusa chave com mais de 30 caracteres ou fora da
     * caixa alta, então o cabeçalho em caixa-alta matemática Unicode não entra aqui por construção.
     *
     * @return array<string, mixed>
     */
    public static function telefone(string $texto): array
    {
        $e = self::escalares($texto);

        return [
            'telefone' => self::digitos($e['TELEFONE'] ?? null),
            'nome' => $e['NOME'] ?? null,
            // `CPF/CNPJ` porque a origem não separa PF de PJ neste comando: linha empresarial
            // devolve o CNPJ na MESMA chave. Quem decide o rótulo é o tamanho, não a fonte.
            'documento' => self::digitos($e['CPF/CNPJ'] ?? null),
            'logradouro' => $e['LOGRADOURO'] ?? null,
            'numero' => $e['NÚMERO'] ?? null,
            'complemento' => $e['COMPLEMENTO'] ?? null,
            'bairro' => $e['BAIRRO'] ?? null,
            'municipio' => $e['CIDADE'] ?? null,
            'uf' => $e['ESTADO'] ?? null,
            'cep' => self::digitos($e['CEP'] ?? null),
        ];
    }

    /**
     * Ficha de `/cpf3`.
     *
     * Vizinhos são descartados de propósito: nome e CPF de gente sem ligação nenhuma com o caso.
     *
     * @return array<string, mixed>
     */
    public static function cpf(string $texto): array
    {
        $e = self::escalares($texto);
        $s = self::secoes($texto);

        return [
            'cpf' => self::digitos($e['CPF'] ?? null),
            'nome' => $e['NOME'] ?? null,
            'nascimento' => $e['NASCIMENTO'] ?? null,
            'idade' => isset($e['IDADE']) ? (int) $e['IDADE'] : null,
            'sexo' => $e['SEXO'] ?? null,
            'mae' => $e['MÃE'] ?? null,
            'pai' => $e['PAI'] ?? null,
            'titulo_eleitoral' => self::digitos($e['TÍTULO ELEITORAL'] ?? null),
            'pis' => self::digitos($e['PIS'] ?? null),
            'rg' => $e['RG'] ?? null,
            'rg_orgao' => $e['ORGÃO EXPEDIDOR'] ?? null,
            'rg_uf' => $e['UF - RG'] ?? null,
            'nacionalidade' => $e['NACIONALIDADE'] ?? null,
            'escolaridade' => $e['ESCOLARIDADE'] ?? null,
            'estado_civil' => $e['ESTADO CIVIL'] ?? null,
            'profissao' => $e['PROFISSÃO'] ?? null,
            // 🔴 `RENDA PRESUMIDA` é lida e DESCARTADA de propósito (2026-08-27). A origem devolve
            // um palpite sem método declarado, que na tela virava número com duas casas ao lado de
            // dado cadastral conferido — e número em ficha de investigação é lido como fato. Não
            // adianta rotular "presumida": o dano é a precisão aparente. Se um dia entrar renda,
            // entra de fonte que diga de onde tirou.
            'status_receita' => $e['STATUS RECEITA FEDERAL'] ?? null,
            'emails' => $s['E-MAILS'] ?? [],
            'enderecos' => self::enderecos($s['ENDEREÇOS'] ?? []),
            'telefones' => [
                ...self::telefones($s['TELEFONES PROPRIETÁRIO'] ?? [], 'proprietario'),
                ...self::telefones($s['TELEFONES COMERCIAIS'] ?? [], 'comercial'),
                ...self::telefones($s['TELEFONES REFERENCIAIS'] ?? [], 'referencial'),
            ],
            'parentes' => self::blocos($s['POSSÍVEIS PARENTES'] ?? [], ['NOME' => 'nome', 'CPF' => 'cpf', 'PARENTESCO' => 'parentesco']),
            'societario' => self::blocos($s['PARTICIPAÇÃO SOCIETÁRIA'] ?? [], ['CNPJ' => 'cnpj', 'CARGO' => 'cargo']),
        ];
    }

    /**
     * Ficha de `/placa` — MEDIDA em 2026-08-27 contra a resposta real (fixture `placa.txt`).
     *
     * 🔴 **É a única resposta do bot que nomeia o proprietário ATUAL, e é por isso que ela existe
     * no produto.** A busca reversa por CPF (`historico_veicular`, Direct Data) devolve retrato
     * anual sem data de aquisição: o carro vendido em 2019 chega na mesma relação do que o alvo
     * dirige hoje. Aqui o registro diz de quem é agora — e o `EMISSÃO ULTIMO CRV` diz desde quando,
     * com a ressalva do próprio campo (ver abaixo).
     *
     * ⚠️ **`EMISSÃO ULTIMO CRV` NÃO é data de transferência, é TETO dela.** O CRV é reemitido a
     * cada transferência, mas também em segunda via, mudança de característica e mudança de
     * município. Então ele prova "o dono de hoje tem o carro desde no máximo esta data" — e nada
     * além. Vender isso como data de venda é afirmar o que o campo não afirma; em fraude à execução
     * (art. 792 CPC) a diferença entre teto e data exata é a diferença entre indício e prova.
     *
     * 🔴 **`USUÁRIO` é o rodapé do bot com o nome da NOSSA conta, não um dado do veículo.** Fica
     * fora da estrutura de propósito: gravá-lo poria o operador da ponte dentro do resultado que o
     * cliente compra.
     *
     * @return array<string, mixed>
     */
    public static function placa(string $texto): array
    {
        $e = self::escalares($texto);
        $pessoas = self::pessoas($texto);

        return [
            'placa' => self::alfanumerico($e['PLACA'] ?? null),
            'situacao' => $e['SITUAÇÃO'] ?? null,
            'chassi' => self::alfanumerico($e['CHASSI'] ?? null),
            'renavam' => self::digitos($e['RENAVAM'] ?? null),
            'marca_modelo' => $e['MARCA/MODELO'] ?? null,
            'cor' => $e['COR'] ?? null,
            'ano_fabricacao' => $e['ANO - FABRICAÇÃO'] ?? null,
            'ano_modelo' => $e['ANO - MODELO'] ?? null,
            'municipio' => $e['MUNICIPIO'] ?? null,
            'uf' => $e['ESTADO'] ?? null,
            'tipo_veiculo' => $e['TIPO DE VEICULO'] ?? null,
            'especie' => $e['ESPECIE'] ?? null,
            'combustivel' => $e['COMBUSTIVEL'] ?? null,
            'origem' => $e['ORIGEM'] ?? null,
            // Data-teto da posse atual. Nome do campo diz o que ele é, não o que gostaríamos que
            // fosse — quem lê `emissao_ultimo_crv` não confunde com data de venda.
            'emissao_ultimo_crv' => $e['EMISSÃO ULTIMO CRV'] ?? null,
            'atualizado_em' => $e['ULTIMA ATUALIZAÇÃO'] ?? null,
            'restricoes' => self::restricoes($e),
            'proprietario' => $pessoas['PROPRIETÁRIO'] ?? null,
            'possuidor' => $pessoas['POSSUIDOR'] ?? null,
        ];
    }

    /** @return list<string> */
    private static function linhas(string $texto): array
    {
        return preg_split('/\R/', $texto) ?: [];
    }

    /**
     * Tira bullet e o que vem colado nele.
     *
     * 🔴 O `ltrim` com lista de caracteres opera por BYTE, e `•` são três bytes. Espaço
     * inquebrável e zero-width — que mensagem de Telegram carrega com frequência — não estavam na
     * lista e sobravam grudados na chave: `CPF` deixava de casar com `CPF`, o campo sumia em
     * silêncio, e ficha parcial é o pior modo de falha de um parser sem contrato. Pior ainda, uma
     * linha começando com outro caractere da mesma família (`…` = `E2 80 A6`) tinha os dois
     * primeiros bytes arrancados e virava lixo. A varredura `/u` resolve os dois de uma vez.
     */
    private static function semBullet(string $linha): string
    {
        return preg_replace('/^[\s•\x{2022}\x{00A0}\x{200B}\x{FEFF}]+/u', '', $linha) ?? $linha;
    }

    /** `• CHAVE: valor` ou `CHAVE: valor` (os blocos de parentes não levam bullet). */
    private static function parDaLinha(string $linha): ?array
    {
        $limpa = self::semBullet($linha);

        if (! str_contains($limpa, ':')) {
            return null;
        }

        [$chave, $valor] = explode(':', $limpa, 2);
        $chave = trim($chave);

        // Chave de verdade é curta e em caixa alta. Sem isto, uma linha de endereço com dois
        // pontos no meio viraria "campo".
        if ($chave === '' || mb_strlen($chave) > 30 || mb_strtoupper($chave) !== $chave) {
            return null;
        }

        return [$chave, self::limpar($valor)];
    }

    /** @return array<string, string> */
    private static function escalares(string $texto): array
    {
        $campos = [];

        foreach (self::linhas($texto) as $linha) {
            if (! str_starts_with(trim($linha), '•')) {
                continue;
            }

            [$chave, $valor] = self::parDaLinha($linha) ?? [null, null];

            // Primeira ocorrência vence: `NOME` aparece na ficha e de novo dentro de "parentes".
            if ($chave !== null && $valor !== null && ! isset($campos[$chave])) {
                $campos[$chave] = $valor;
            }
        }

        return $campos;
    }

    /**
     * Seções: `• CHAVE:` sem valor na linha, e o conteúdo nas linhas seguintes até o próximo `•`.
     *
     * @return array<string, list<string>>
     */
    private static function secoes(string $texto): array
    {
        $secoes = [];
        $atual = null;

        foreach (self::linhas($texto) as $linha) {
            $trim = trim($linha);

            if (str_starts_with($trim, '•')) {
                $limpa = self::semBullet($trim);
                [$chave, $valor] = self::parDaLinha($linha) ?? [null, null];

                // Abre seção só quando a chave vem sem valor na própria linha.
                $atual = ($chave !== null && $valor === null && str_ends_with(rtrim($limpa), ':')) ? $chave : null;

                if ($atual !== null) {
                    $secoes[$atual] = [];
                }

                continue;
            }

            // Linha que é só sentinela (`SEM INFORMAÇÃO`, `NULL`) não é item de lista: entraria
            // como um e-mail, um endereço ou um telefone que não existe.
            if ($atual !== null && self::limpar($trim) !== null) {
                $secoes[$atual][] = $trim;
            }
        }

        return $secoes;
    }

    /**
     * Endereços de `/cpf3`: a linha vem MONTADA, e o campo vazio pode chegar como `NULL` literal.
     *
     * `R CERAMICA, 103 - E PROX PANUFICADORA SAO - NULL, SIMOES FILHO-BA 43700000` (ficha real,
     * 2026-11-06) tinha o BAIRRO assim. Aqui o sentinela não cabe em {@see self::limpar()}, que só
     * olha valor inteiro: ele está no meio de uma linha cujo resto é bom.
     *
     * 🔴 **O separador FICA.** {@see \App\Support\Mapas\EnderecoTexto::partes()} ancora na forma
     * `LOGRADOURO, NÚMERO - COMPLEMENTO - BAIRRO, MUNICÍPIO-UF CEP`, e vazio ali já é parte válida
     * — colapsar o hífen que sobrou faria o bairro ser lido como número, e o nó nasceria sem token
     * de mapa. Tira-se a palavra, não a vírgula nem o hífen.
     *
     * @param  list<string>  $linhas
     * @return list<string>
     */
    private static function enderecos(array $linhas): array
    {
        $saida = [];

        foreach ($linhas as $linha) {
            // `NULL` como CAMPO inteiro, nunca dentro de palavra: vizinho é separador ou borda.
            // Só a PALAVRA sai; o espaçamento da origem fica como está, porque quem lê as partes
            // normaliza espaço de qualquer jeito e mexer nele seria reescrever linha que está boa.
            $limpa = rtrim((string) preg_replace('/(?<![\p{L}\p{N}])'.self::NULO.'(?![\p{L}\p{N}])/iu', '', $linha));

            if (self::limpar($limpa) !== null) {
                $saida[] = $limpa;
            }
        }

        return $saida;
    }

    /**
     * `67999710175 - CLARO`. Operadora `NÃO INFORMADO` vira `null`.
     *
     * @param  list<string>  $linhas
     * @return list<array{numero: string, operadora: ?string, tipo: string}>
     */
    private static function telefones(array $linhas, string $tipo): array
    {
        $saida = [];

        foreach ($linhas as $linha) {
            [$numero, $operadora] = array_pad(explode(' - ', $linha, 2), 2, null);
            $numero = self::digitos($numero);

            if ($numero === null) {
                continue;
            }

            $operadora = self::limpar((string) $operadora);

            $saida[] = [
                'numero' => $numero,
                'operadora' => $operadora === 'NÃO INFORMADO' ? null : $operadora,
                'tipo' => $tipo,
            ];
        }

        return $saida;
    }

    /**
     * Blocos repetidos `CHAVE: valor`, um registro por vez que a PRIMEIRA chave reaparece.
     *
     * @param  list<string>  $linhas
     * @param  array<string, string>  $mapa
     * @return list<array<string, string|null>>
     */
    private static function blocos(array $linhas, array $mapa): array
    {
        $abre = array_key_first($mapa);
        $registros = [];
        $atual = null;

        foreach ($linhas as $linha) {
            [$chave, $valor] = self::parDaLinha($linha) ?? [null, null];

            if ($chave === null || ! isset($mapa[$chave])) {
                continue;
            }

            if ($chave === $abre) {
                if ($atual !== null) {
                    $registros[] = $atual;
                }

                $atual = array_fill_keys(array_values($mapa), null);
            }

            if ($atual !== null) {
                $campo = $mapa[$chave];
                $atual[$campo] = in_array($campo, ['cpf', 'cnpj'], true) ? self::digitos($valor) : $valor;
            }
        }

        if ($atual !== null) {
            $registros[] = $atual;
        }

        return $registros;
    }

    /**
     * Blocos de PESSOA da resposta de `/placa`: `• PROPRIETÁRIO` (sem dois-pontos) abre a seção, e
     * `CPF/CNPJ`/`NOME` nas linhas seguintes a preenchem. `• POSSUIDOR` abre a próxima.
     *
     * 🔴 Não dá para reaproveitar `escalares()` aqui, e a razão é sutil: lá a PRIMEIRA ocorrência
     * vence, então `NOME` e `CPF/CNPJ` devolveriam sempre o proprietário e o possuidor sumiria em
     * silêncio. Nos casos que importam para execução — alienação fiduciária, leasing, veículo
     * apreendido — proprietário e possuidor são pessoas DIFERENTES, e é justamente essa diferença
     * que decide se há o que penhorar.
     *
     * Qualquer chave fora de `CPF/CNPJ`/`NOME` fecha o bloco aberto: é o que impede o rodapé
     * `• USUÁRIO: ...` de ser lido como parte do possuidor.
     *
     * @return array<string, array{documento: ?string, nome: ?string}>
     */
    private static function pessoas(string $texto): array
    {
        $cabecalhos = ['PROPRIETÁRIO', 'POSSUIDOR'];
        $pessoas = [];
        $atual = null;

        foreach (self::linhas($texto) as $linha) {
            $trim = trim($linha);

            if ($trim === '') {
                continue;
            }

            $limpa = trim(self::semBullet($trim));

            // Cabeçalho de bloco: bullet, caixa alta, SEM dois-pontos. É o formato que o bot usa
            // para abrir a seção da pessoa.
            if (in_array($limpa, $cabecalhos, true)) {
                $atual = $limpa;
                $pessoas[$atual] ??= ['documento' => null, 'nome' => null];

                continue;
            }

            if ($atual === null) {
                continue;
            }

            [$chave, $valor] = self::parDaLinha($linha) ?? [null, null];

            match ($chave) {
                'CPF/CNPJ' => $pessoas[$atual]['documento'] = self::digitos($valor),
                'NOME' => $pessoas[$atual]['nome'] = $valor,
                // Chave desconhecida (ou linha sem par) fecha o bloco: o que vem depois do par
                // CPF+NOME não pertence mais a esta pessoa.
                default => $atual = null,
            };
        }

        // Bloco sem nenhum dos dois campos é cabeçalho solto, não pessoa.
        return array_filter(
            $pessoas,
            fn (array $p) => $p['documento'] !== null || $p['nome'] !== null,
        );
    }

    /**
     * Restrições de `RESTRIÇÃO 1..N`, sem as posições vazias.
     *
     * 🔴 `SEM RESTRICAO` é o preenchedor de slot do bot, não uma restrição chamada "sem restrição"
     * — e não é o sentinela `SEM INFORMAÇÃO`, então `limpar()` não o derruba. Deixá-lo passar
     * desenharia três tags cinzas dizendo "SEM RESTRICAO" ao lado da que importa.
     *
     * @param  array<string, string>  $escalares
     * @return list<string>
     */
    private static function restricoes(array $escalares): array
    {
        $restricoes = [];

        foreach ($escalares as $chave => $valor) {
            if (! str_starts_with($chave, 'RESTRIÇÃO')) {
                continue;
            }

            $valor = trim($valor);

            if ($valor === '' || $valor === 'SEM RESTRICAO' || $valor === self::VAZIO) {
                continue;
            }

            $restricoes[] = $valor;
        }

        return array_values(array_unique($restricoes));
    }

    /** Placa e chassi: só letra e número, caixa alta. `OOU-3291` e `OOU3291` viram a mesma coisa. */
    private static function alfanumerico(?string $valor): ?string
    {
        $valor = self::limpar($valor);
        $limpo = $valor === null ? '' : (preg_replace('/[^A-Za-z0-9]/', '', $valor) ?? '');

        return $limpo === '' ? null : mb_strtoupper($limpo);
    }

    /** `SEM INFORMAÇÃO` e vazio viram `null` — nunca texto. */
    private static function limpar(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        return ($valor === '' || $valor === self::VAZIO || mb_strtoupper($valor) === self::NULO) ? null : $valor;
    }

    private static function digitos(?string $valor): ?string
    {
        $valor = self::limpar($valor);
        $digitos = $valor === null ? '' : (preg_replace('/\D/', '', $valor) ?? '');

        return $digitos === '' ? null : $digitos;
    }
}
