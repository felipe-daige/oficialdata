<?php

namespace App\Console\Commands;

use App\Services\Consultas\Cartorio\RegistroPedidosCartorio;
use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * `registradores/certid/pedido` — sonda de PARÂMETRO, não de produto.
 * Contrato em `docs/provedores/infosimples/registradores-certid.md` (autoridade).
 *
 * Existe para responder a única incógnita que sobrou do contrato: **a InfoSimples fixa
 * `PedidoPor = 4` (Nº de Matrícula/CNM)?** A tela do portal exige um segundo campo obrigatório,
 * `TipoCertidao_ddlPedidoPor`, que é a chave de busca do documento e **não tem parâmetro na API**.
 * Se ela fixa `4`, os 7 tipos que não aceitam matrícula estão fora do produto; se não fixa, falta
 * descobrir como escolhe.
 *
 * 🔴 **Diferente dos outros probes desta família, `certid/pedido` PROTOCOLA ato registral.** Um
 * `200` aqui não é sucesso: é R$ 76,98 de emolumento gasto, não estornável. Por isso o comando
 * recusa, sem `--protocolar`, todo tipo que aceite matrícula como chave de busca — são justamente
 * os que o portal consegue atender. O param é TEXTO sem acento, não o inteiro do portal:
 *
 *   php artisan consulta:probe-registradores-certid   # tipo-lixo — não há o que protocolar
 *   php artisan consulta:probe-registradores-certid --tipo="Positiva/Negativa de Propriedade"
 *
 * Ordem recomendada: rodar primeiro o tipo-lixo (risco zero, e o `608` enumera os tipos ATIVOS
 * naquele cartório), e só então um tipo válido que não aceite matrícula. Erro de parâmetro é
 * faturado pela InfoSimples (~R$ 0,28) e **não** gasta emolumento — é o que torna a sonda barata.
 *
 * Salva o `raw` em disco sem credencial. A senha nunca é impressa.
 */
class ProbeRegistradoresCertidCommand extends Command
{
    /**
     * Tipos que o portal atende com `Pedido Por = Nº de Matrícula/CNM`. Mandar `matricula` neles
     * pode PROTOCOLAR de verdade, então não servem como sonda de parâmetro.
     *
     * 🔴 Grafia exata da API, **sem acento** — enumerada pelo próprio `608` de 2026-08-12. O param
     * é TEXTO, não o inteiro do `<option value>` do portal. Comparação normalizada em
     * `protocolaria()` para que "matricula - inteiro teor" também caia no guard.
     */
    private const TIPOS_QUE_PROTOCOLAM = [
        'Matricula - Inteiro Teor',
        'Vintenaria',
        'Documento Arquivado',
        'Cadeia Dominial (Filiacao ate origem)',
    ];

    /**
     * Tipo inválido de propósito. 🔴 Tem que ser uma PALAVRA sem sobreposição com nenhum rótulo do
     * portal: o `607` de 2026-08-12 ("o parâmetro 'tipo_certidao' deve ter uma palavra completa")
     * provou que o param é TEXTO, não o inteiro do `<option value>`, e um validador que casa por
     * palavra pode aceitar "inteiro" como "Matrícula - Inteiro Teor" — e aí protocola.
     */
    private const TIPO_INVALIDO = 'zzprobezz';

    protected $signature = 'consulta:probe-registradores-certid'
        .' {--tipo= : tipo_certidao a sondar (default: '.self::TIPO_INVALIDO.', inválido de propósito)}'
        .' {--matricula=10000 : matrícula usada como isca do parâmetro}'
        .' {--uf=SP}'
        .' {--municipio=Taquaritinga}'
        .' {--cartorio=1}'
        .' {--protocolar : LIBERA os tipos que gastam emolumento. Exige confirmação digitada; --force NÃO pula}'
        .' {--user-id=1 : dono do bloqueio gravado quando o pedido protocola}'
        .' {--salvar= : caminho do JSON (default: storage/app/probes/registradores-certid-<tipo>-<data>.json)}'
        .' {--nao-salvar : não grava o raw em disco}'
        .' {--force : pula a confirmação (só das sondas SEM emolumento)}';

    protected $description = 'Sonda de parâmetro do certid/pedido (recusa os tipos que protocolam emolumento)';

    public function handle(InfoSimplesProvider $provider, RegistroPedidosCartorio $registro): int
    {
        $login = trim((string) config('consultas.registradores.login', ''));
        $senha = (string) config('consultas.registradores.senha', '');

        if ($login === '' || $senha === '') {
            $this->error('Sem credencial do RI Digital em config/consultas.php '
                .'(registradores.login/senha → CONSULTAS_REGISTRADORES_LOGIN/_SENHA no .env).');

            return self::FAILURE;
        }

        $tipo = trim((string) $this->option('tipo')) ?: self::TIPO_INVALIDO;

        $protocola = $this->protocolaria($tipo);

        // 🔴 `TIPOS_QUE_PROTOCOLAM` foi medido em UM cartório (Taquaritinga/SP 1º RI) e o domínio
        // de tipos varia por cartório — 11 lá, 17 na Bahia, 5 em Pernambuco. Num cartório onde
        // outro tipo aceite "Nº de Matrícula/CNM", `protocolaria()` diria false, a confirmação
        // digitada seria pulada e a sonda protocolaria um ato registral de verdade. Fora do
        // cartório medido, todo tipo é tratado como se protocolasse.
        if (! $protocola && ! $this->medidoAqui()) {
            $protocola = true;
        }

        if ($protocola && ! $this->option('protocolar')) {
            $this->error("tipo_certidao={$tipo} aceita matrícula como chave de busca: o portal "
                .'consegue atender e o pedido PROTOCOLA — R$ 76,98 de emolumento, não estornável. '
                .'Este comando é sonda de parâmetro, não fluxo de venda.');
            $this->line('Para sondar sem gastar, use um tipo que NÃO aceite matrícula (ex.: '
                .'--tipo="Positiva/Negativa de Propriedade") ou o inválido (--tipo='
                .self::TIPO_INVALIDO.').');
            $this->line('Para gastar de propósito, some --protocolar.');

            return self::FAILURE;
        }

        $params = [
            'email' => $login,
            'senha' => $senha,
            'uf' => trim((string) $this->option('uf')),
            'municipio' => trim((string) $this->option('municipio')),
            'cartorio' => trim((string) $this->option('cartorio')),
            'tipo_certidao' => $tipo,
            'matricula' => trim((string) $this->option('matricula')),
        ];

        $tipoLogin = trim((string) config('consultas.registradores.tipo_login', ''));
        if ($tipoLogin !== '') {
            $params['tipo_login'] = $tipoLogin;
        }

        $this->warn('⚠️  1 chamada PAGA (~R$ 0,28) à InfoSimples.');
        $this->line(match (true) {
            $protocola => "🔴 tipo_certidao={$tipo} ACEITA matrícula como chave: o desfecho esperado é "
                .'protocolo real, com emolumento de R$ 76,98 gasto e não estornável.',
            $tipo === self::TIPO_INVALIDO => '✅ tipo_certidao='.self::TIPO_INVALIDO.': palavra sem '
                .'sobreposição com rótulo nenhum do portal, logo não existe documento a emitir e NÃO '
                .'há emolumento em nenhum desfecho.',
            default => "⚠️  tipo_certidao={$tipo} é válido no catálogo, mas NÃO aceita matrícula como "
                .'chave — a recusa esperada é de parâmetro, sem emolumento. Se vier `200`, houve '
                .'protocolo real.',
        });
        $this->line('Conta: '.$this->mascarar($login).' | tipo_login: '
            .($tipoLogin === '' ? '(vazio — não será enviado)' : $tipoLogin));
        $this->line('Alvo: matrícula '.$params['matricula'].' | '.$params['municipio'].'/'
            .$params['uf'].' | cartório '.$params['cartorio']);

        // 🔴 A confirmação do gasto NÃO é pulável por --force. `--force` existe para automatizar as
        // sondas baratas; emolumento de R$ 76,98 não é coisa que se aprova por flag em histórico de
        // shell. Exige a palavra digitada, agora.
        if ($protocola) {
            $this->newLine();
            $this->error('🔴 ESTE PEDIDO PROTOCOLA ATO REGISTRAL. R$ 76,98 de emolumento, NÃO '
                .'ESTORNÁVEL pelo cartório. Não existe desfazer.');

            if ($this->ask('Digite PROTOCOLAR para confirmar') !== 'PROTOCOLAR') {
                $this->line('Abortado. Nada foi chamado.');

                return self::SUCCESS;
            }
        } elseif (! $this->option('force') && ! $this->confirm('Rodar?', false)) {
            return self::SUCCESS;
        }

        $r = $provider->consultar('registradores/certid/pedido', $params);
        $raw = $r->raw;
        $code = (int) ($raw['code'] ?? 0);

        $this->newLine();
        $this->line('status: '.$r->status.' | code: '.$code
            .' | billable: '.var_export($raw['header']['billable'] ?? null, true)
            .' | price: '.($raw['header']['price'] ?? '?'));
        $this->line('code_message: '.($raw['code_message'] ?? ''));
        $this->line('errors: '.json_encode($raw['errors'] ?? [], JSON_UNESCAPED_UNICODE));

        $caminho = $this->salvar($raw, $tipo);
        if ($caminho !== null) {
            $this->line('raw salvo em: '.$caminho.' (sem credencial)');
        }

        $this->veredito($raw, $code, $tipo);
        $this->registrarBloqueio($raw, $code, $params, $registro);

        return self::SUCCESS;
    }

    /**
     * Protocolou = a matrícula fica bloqueada no portal para o próximo pedido. Se isso não entrar em
     * `cartorio_documentos_pedidos`, o gate de venda do produto fica cego e a próxima venda volta
     * `620` FATURADA — exatamente o laço que custou R$ 132,00 na matrícula (lotes #298 a #300).
     * Registrar aqui é barato; esquecer não é.
     */
    private function registrarBloqueio(
        array $raw,
        int $code,
        array $params,
        RegistroPedidosCartorio $registro,
    ): void {
        $numeroPedido = (string) (((array) (($raw['data'][0] ?? [])))['numero_pedido'] ?? '');

        if ($code !== 200 || $numeroPedido === '') {
            return;
        }

        $linha = $registro->registrar(
            'registradores_certidao',
            [
                'matricula' => $params['matricula'],
                'cartorio' => $params['cartorio'],
                'municipio' => $params['municipio'],
                'uf' => $params['uf'],
            ],
            (int) $this->option('user-id'),
            'protocolo',
            $numeroPedido,
        );

        $this->newLine();
        $this->line($linha !== null
            ? "✅ Bloqueio registrado (documento `registradores_certidao`, pedido {$numeroPedido}). "
                .'O gate de venda enxerga a partir de agora.'
            : '⚠️  NÃO consegui registrar o bloqueio — gravar à mão em `cartorio_documentos_pedidos`, '
                .'senão a próxima venda desta matrícula volta `620` faturada.');
    }

    /**
     * O valor do probe está no ERRO, não no dado: é a mensagem que revela se a InfoSimples escolheu
     * um `Pedido Por` por conta própria e qual.
     */
    private function veredito(array $raw, int $code, string $tipo): void
    {
        $texto = mb_strtolower(json_encode($raw, JSON_UNESCAPED_UNICODE) ?: '');
        $this->newLine();

        if ($code === 200) {
            $this->error('🔴 `200` — o pedido foi ACEITO. Se veio `numero_pedido`, houve protocolo '
                .'real e emolumento gasto. Conferir em CertidaoDigital/lstPedidos.aspx AGORA e '
                .'registrar em cartorio_documentos_pedidos.');
            $this->line('Leitura de parâmetro: a InfoSimples NÃO valida o par tipo × chave de busca '
                .'— a trava tem que ser nossa, antes da chamada.');

            return;
        }

        foreach (['pedido por', 'pedidopor', 'chave', 'matrícula/cnm', 'matricula/cnm'] as $pista) {
            if (str_contains($texto, $pista)) {
                $this->line("✅ A resposta cita «{$pista}» — o erro revelou o campo. Colar o trecho "
                    .'em docs/provedores/infosimples/registradores-certid.md.');

                return;
            }
        }

        $this->line($code === 606 || $code === 607
            ? '⏸️  Recusa de parâmetro sem citar a chave de busca. Leitura provável: a InfoSimples '
                .'preenche `Pedido Por` sozinha (provavelmente `4`) e o portal recusou o par '
                ."tipo={$tipo} × matrícula. Isso ainda RESPONDE a pergunta: os tipos que não aceitam "
                .'matrícula estão fora do alcance do endpoint.'
            : '⚠️  Desfecho fora do previsto. Ler o raw salvo antes de concluir qualquer coisa.');
    }

    /**
     * Guard do dinheiro: casa por acento/caixa/espaço normalizados, porque o operador vai digitar
     * "Matrícula - Inteiro Teor" (com acento, como o portal mostra) e a API quer sem. Um guard que
     * só compara string crua deixaria justamente essa grafia passar — e ela protocola R$ 76,98.
     */
    /** O par município+cartório onde `TIPOS_QUE_PROTOCOLAM` foi efetivamente medido. */
    private function medidoAqui(): bool
    {
        return \Illuminate\Support\Str::slug((string) $this->option('municipio')) === 'taquaritinga'
            && strtoupper(trim((string) $this->option('uf'))) === 'SP'
            && (int) preg_replace('/\D/', '', (string) $this->option('cartorio')) === 1;
    }

    private function protocolaria(string $tipo): bool
    {
        $normalizar = static function (string $s): string {
            $s = mb_strtolower(trim($s));
            $s = strtr($s, [
                'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e',
                'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
            ]);

            return preg_replace('/\s+/', ' ', $s) ?? $s;
        };

        $alvo = $normalizar($tipo);

        foreach (self::TIPOS_QUE_PROTOCOLAM as $proibido) {
            if ($alvo === $normalizar($proibido)) {
                return true;
            }
        }

        return false;
    }

    private function salvar(array $raw, string $tipo): ?string
    {
        if ($this->option('nao-salvar')) {
            return null;
        }

        // A credencial não pode ir para o disco: o arquivo é feito para ser colado em doc.
        // 🔴 A InfoSimples DEVOLVE os parâmetros enviados em `header.parameters`, inclusive `email`
        // e `senha_md5` — limpar só `_params`/`params` deixava a credencial no arquivo enquanto o
        // comando imprimia "sem credencial". Medido no raw do `600` de 2026-08-12.
        unset($raw['_params'], $raw['params']);

        foreach (['email', 'senha', 'senha_md5', 'tipo_login_md5', 'pkcs12_cert', 'pkcs12_pass'] as $campo) {
            if (isset($raw['header']['parameters'][$campo])) {
                $raw['header']['parameters'][$campo] = '[removido]';
            }
        }

        $caminho = trim((string) $this->option('salvar'))
            // Sanitiza: o tipo é texto livre com barra ("Positiva/Negativa de Propriedade"), que
            // aninharia diretório sem avisar, e `../` escaparia do diretório de probes. O comando
            // imprime "raw salvo em" — apontar para onde o operador não vai procurar é pior que
            // não salvar.
            ?: 'probes/registradores-certid-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', $tipo)
                .'-'.now()->format('Ymd-His').'.json';

        Storage::disk('local')->put($caminho, json_encode(
            $raw,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ) ?: '{}');

        return Storage::disk('local')->path($caminho);
    }

    private function mascarar(string $login): string
    {
        [$usuario, $dominio] = array_pad(explode('@', $login, 2), 2, '');

        return mb_substr($usuario, 0, 2).str_repeat('*', max(0, mb_strlen($usuario) - 2))
            .($dominio !== '' ? '@'.$dominio : '');
    }
}
