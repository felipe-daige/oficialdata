<?php

namespace App\Console\Commands;

use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Etapa 2 do RI Digital do ONR: busca o documento de um pedido já protocolado
 * (`docs/verticais/advocacia/expansao-endpoints-sp-brasil.md` §F6, contrato em
 * `docs/provedores/infosimples/registradores-matric.md`).
 *
 * **Não usa saldo do portal.** O emolumento já saiu no `matric/pedido`; repetir o `download` custa
 * só a chamada da InfoSimples, nunca outro emolumento. Por isso este comando é seguro de rodar
 * quantas vezes for preciso — ao contrário do `consulta:probe-registradores-pedido`.
 *
 * Existe para responder a incógnita que sobrou do smoke: **qual a chave real do corpo da
 * matrícula**. Hoje `RegistradoresMatriculaFonte::conteudoDe()` lê quatro candidatas às cegas
 * (`CANDIDATAS_CONTEUDO`), porque nenhum `200` real foi visto — o smoke anterior esbarrou em saldo
 * zerado. Sem esta conferência, a fonte pode protocolar, cobrar e devolver card vazio.
 *
 *   php artisan consulta:probe-registradores-download --numero-pedido=123456
 *
 * Salva o `raw` completo em disco por padrão: o pedido custou emolumento e não há segundo tiro
 * dentro do orçamento — perder o payload no scrollback do terminal seria pagar duas vezes pela
 * mesma informação. Credencial é removida antes de gravar; a senha nunca é impressa.
 */
class ProbeRegistradoresDownloadCommand extends Command
{
    protected $signature = 'consulta:probe-registradores-download'
        .' {--numero-pedido= : protocolo devolvido pelo matric/pedido}'
        .' {--salvar= : caminho do JSON (default: storage/app/probes/registradores-download-<pedido>.json)}'
        .' {--nao-salvar : não grava o raw em disco}'
        .' {--trecho=600 : quantos caracteres do conteúdo imprimir}'
        .' {--force : pula a confirmação}';

    protected $description = 'Etapa 2 do RI Digital: baixa o documento de um pedido já pago (não gasta emolumento)';

    public function handle(InfoSimplesProvider $provider): int
    {
        $login = trim((string) config('consultas.registradores.login', ''));
        $senha = (string) config('consultas.registradores.senha', '');

        if ($login === '' || $senha === '') {
            $this->error('Sem credencial do RI Digital em config/consultas.php '
                .'(registradores.login/senha → CONSULTAS_REGISTRADORES_LOGIN/_SENHA no .env).');

            return self::FAILURE;
        }

        $numeroPedido = trim((string) $this->option('numero-pedido'));

        if ($numeroPedido === '') {
            $this->error('Informe --numero-pedido. Ele sai no `data[0].numero_pedido` do '
                .'`consulta:probe-registradores-pedido` (ou da tabela de pedidos represados).');

            return self::FAILURE;
        }

        $params = ['email' => $login, 'senha' => $senha];
        $tipoLogin = trim((string) config('consultas.registradores.tipo_login', ''));
        if ($tipoLogin !== '') {
            $params['tipo_login'] = $tipoLogin;
        }
        $params['numero_pedido'] = $numeroPedido;

        $this->warn('⚠️  1 chamada PAGA à InfoSimples. NÃO usa saldo do portal — o emolumento já foi '
            .'pago no pedido, este comando não cobra outro.');
        $this->line('numero_pedido: '.$numeroPedido.' | tipo_login: '
            .($tipoLogin === '' ? '(vazio — não será enviado)' : $tipoLogin));

        if (! $this->option('force') && ! $this->confirm('Rodar?', true)) {
            return self::SUCCESS;
        }

        $r = $provider->consultar('registradores/matric/download', $params);
        $raw = $r->raw;
        $code = (int) ($raw['code'] ?? 0);

        $this->newLine();
        $this->line('status: '.$r->status.' | code: '.$code
            .' | billable: '.var_export($raw['header']['billable'] ?? null, true)
            .' | price: '.($raw['header']['price'] ?? '?'));
        $this->line('code_message: '.($raw['code_message'] ?? ''));
        $this->line('errors: '.json_encode($raw['errors'] ?? [], JSON_UNESCAPED_UNICODE));

        $data = $raw['data'][0] ?? [];

        $caminho = $this->salvar($raw, $numeroPedido);
        if ($caminho !== null) {
            $this->line('raw salvo em: '.$caminho.' (sem credencial)');
        }

        if ($data === []) {
            $this->newLine();
            $this->line($code === 200
                ? '⏸️  `200` sem `data[0]`: pedido provavelmente ainda não assentou no portal. '
                    .'A visualização é imediata, mas esperar 1 min e repetir é grátis em emolumento.'
                : '🔴 Sem `data[0]`. Ler `errors` acima — o pedido continua pago e o download pode '
                    .'ser repetido sem custo de emolumento.');

            return self::SUCCESS;
        }

        // O mapa de chave → tamanho é o achado central: o corpo da matrícula é o campo gigante, e
        // ele denuncia a chave real mesmo que o nome não esteja entre as candidatas.
        $this->newLine();
        $this->line('data[0] — chave: tipo/tamanho');
        foreach ($data as $chave => $valor) {
            $this->line(sprintf('   %-24s %s', $chave.':', $this->descrever($valor)));
        }

        $this->conferirCandidatas($data);

        return self::SUCCESS;
    }

    /**
     * O veredito que justifica o comando: a fonte só renderiza se uma das candidatas casar. Uma
     * chave nova e grande no payload é sinal de que `CANDIDATAS_CONTEUDO` precisa dela.
     */
    private function conferirCandidatas(array $data): void
    {
        $candidatas = RegistradoresMatriculaFonte::CANDIDATAS_CONTEUDO;

        $acertou = null;
        foreach ($candidatas as $chave) {
            if (trim((string) ($data[$chave] ?? '')) !== '') {
                $acertou = $chave;
                break;
            }
        }

        $this->newLine();

        if ($acertou !== null) {
            $this->line("✅ VEREDITO: `conteudoDe()` acerta pela chave `{$acertou}`. A fonte renderiza "
                .'o conteúdo sem mudança de código.');
            $trecho = (int) $this->option('trecho');
            if ($trecho > 0) {
                $this->newLine();
                $this->line('--- primeiros '.$trecho.' caracteres de `'.$acertou.'` ---');
                $this->line(mb_substr(trim((string) $data[$acertou]), 0, $trecho));
            }

            return;
        }

        // Forma NORMAL, medida no pedido VM030132758 (2026-08-11): a entrega é o PDF, e nenhum campo
        // de texto vem junto. Alarmar aqui treinaria a ignorar o alarme.
        if (isset($data['site_receipt'])) {
            $this->line('✅ VEREDITO: entrega por `site_receipt` (PDF), sem texto — a forma esperada. '
                .'A fonte mapeia isso como `comprovante`.');
            $this->line('   URL: '.json_encode($data['site_receipt'], JSON_UNESCAPED_UNICODE));
            $this->warn('   ⚠️  A URL assinada EXPIRA em ~7 dias. Quem consumir tem que arquivar os '
                .'bytes na hora (ComprovanteArquivador), não guardar o link.');

            return;
        }

        $suspeitas = [];
        foreach ($data as $chave => $valor) {
            if (is_string($valor) && mb_strlen($valor) > 200 && ! in_array($chave, $candidatas, true)) {
                $suspeitas[] = $chave.' ('.mb_strlen($valor).' chars)';
            }
        }

        $this->error('🔴 VEREDITO: sem `site_receipt` E sem nenhuma das candidatas ('
            .implode(', ', $candidatas).'). A fonte cobraria e devolveria card vazio.');

        $this->line($suspeitas === []
            ? '   Nenhum campo de texto longo no payload — pedido pago sem entrega identificável. '
                .'Reconciliar por `matric/lista` antes de repetir.'
            : '   Candidatas reais pelo tamanho: '.implode(', ', $suspeitas)
                .' → acrescentar em RegistradoresMatriculaFonte::CANDIDATAS_CONTEUDO.');
    }

    /** @return string|null caminho relativo gravado, ou null quando desligado */
    private function salvar(array $raw, string $numeroPedido): ?string
    {
        if ($this->option('nao-salvar')) {
            return null;
        }

        $caminho = trim((string) $this->option('salvar'))
            ?: 'probes/registradores-download-'.preg_replace('/[^A-Za-z0-9_-]/', '', $numeroPedido).'.json';

        Storage::disk('local')->put(
            $caminho,
            json_encode($this->semCredencial($raw), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );

        return Storage::disk('local')->path($caminho);
    }

    /** A resposta pode ecoar os params; senha/e-mail não vão para disco em hipótese nenhuma. */
    private function semCredencial(array $dados): array
    {
        foreach ($dados as $chave => $valor) {
            if (in_array((string) $chave, ['senha', 'email', 'token', 'pkcs12_pass', 'pkcs12_cert'], true)) {
                $dados[$chave] = '(removido)';

                continue;
            }

            if (is_array($valor)) {
                $dados[$chave] = $this->semCredencial($valor);
            }
        }

        return $dados;
    }

    private function descrever(mixed $valor): string
    {
        if (is_string($valor)) {
            $tamanho = mb_strlen($valor);

            return $tamanho > 120
                ? "string({$tamanho}) — ".mb_substr($valor, 0, 60).'…'
                : 'string('.$tamanho.') '.json_encode($valor, JSON_UNESCAPED_UNICODE);
        }

        if (is_array($valor)) {
            return 'array('.count($valor).') chaves: '.implode(', ', array_keys($valor));
        }

        return get_debug_type($valor).' '.json_encode($valor, JSON_UNESCAPED_UNICODE);
    }
}
