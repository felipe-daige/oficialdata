<?php

namespace App\Console\Commands;

use App\Models\CartorioDocumentoPedido;
use App\Services\Consultas\Cartorio\RegistroPedidosCartorio;
use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * `registradores/matric/lista` — o que o PORTAL diz que já pedimos.
 *
 * **Não usa saldo do portal**: listar não protocola ato registral, então não há emolumento. Custa
 * só a chamada da InfoSimples (~R$ 0,28), e por isso é seguro repetir.
 *
 * Responde quatro perguntas que hoje são suposição, e cada uma decide código:
 *
 * 1. **Quanto dura o bloqueio?** O ONR recusa um segundo pedido da mesma matrícula enquanto o
 *    anterior está vigente. `consultas.registradores.janela_bloqueio_dias` vale 7 por PALPITE (o
 *    link do PDF expira nesse prazo); ninguém mediu. Se a lista trouxer data e estado por pedido, o
 *    número vira medição — e errar para menos reabre o ciclo cobrar-recusar-estornar dos lotes #298
 *    a #300, errar para mais recusa venda legítima.
 *
 * 2. ~~**O `numero_pedido` de um documento já pago volta aqui?**~~ ✅ **SIM**, medido em 2026-08-21:
 *    a lista vem em `data[0].pedidos[]` com `protocolo`, `data`, `matricula` e o rótulo do cartório.
 *    O código que faltava existe desde então — `FonteReconciliavelPorLista` +
 *    `ReconciliacaoMatriculaOnr`, chamados pelo `ProcessarConsultaJob` no `605` e em toda
 *    reexecução do job. Esta sonda continua sendo o instrumento de MEDIÇÃO (e o único jeito de
 *    olhar a conta inteira de fora do motor).
 *
 * 3. **O que a origem sabe bate com o nosso `cartorio_documentos_pedidos`?** Divergência significa
 *    gate calibrado errado: bloqueando quem podia comprar, ou liberando quem vai levar `620`.
 *
 * 4. **A lista cobre `certid/*` também?** 🔴 Não existe `certid/lista` no catálogo. Se esta rota
 *    enxergar os dois produtos, a certidão de inteiro teor nasce com reconciliação pronta; se não,
 *    ela precisa de trava própria ANTES do primeiro pedido — lá o emolumento é R$ 76,54, 3,3× o da
 *    visualização. ⚠️ Enquanto não houver nenhum pedido de certidão na conta, um "não aparece" é
 *    ambíguo (pode ser que não cubra, pode ser que não haja o que listar).
 *
 *   php artisan consulta:probe-registradores-lista
 *
 * Salva o raw em disco por padrão: é o material para colar no contrato
 * (`docs/provedores/infosimples/registradores-matric.md`), que é a autoridade do endpoint. Credencial removida
 * antes de gravar; a senha nunca é impressa.
 */
class ProbeRegistradoresListaCommand extends Command
{
    protected $signature = 'consulta:probe-registradores-lista'
        .' {--salvar= : caminho do JSON (default: storage/app/probes/registradores-lista-<data>.json)}'
        .' {--nao-salvar : não grava o raw em disco}'
        .' {--force : pula a confirmação}';

    protected $description = 'Lista os pedidos do RI Digital na nossa conta (não gasta emolumento)';

    public function handle(InfoSimplesProvider $provider, RegistroPedidosCartorio $registro): int
    {
        $login = trim((string) config('consultas.registradores.login', ''));
        $senha = (string) config('consultas.registradores.senha', '');

        if ($login === '' || $senha === '') {
            $this->error('Sem credencial do RI Digital em config/consultas.php '
                .'(registradores.login/senha → CONSULTAS_REGISTRADORES_LOGIN/_SENHA no .env).');

            return self::FAILURE;
        }

        $params = ['email' => $login, 'senha' => $senha];
        $tipoLogin = trim((string) config('consultas.registradores.tipo_login', ''));
        if ($tipoLogin !== '') {
            $params['tipo_login'] = $tipoLogin;
        }

        $this->warn('⚠️  1 chamada PAGA (~R$ 0,28) à InfoSimples. NÃO usa saldo do portal e NÃO '
            .'protocola pedido — nenhum emolumento é cobrado.');
        $this->line('Conta: '.$this->mascarar($login).' | tipo_login: '
            .($tipoLogin === '' ? '(vazio — não será enviado)' : $tipoLogin));

        if (! $this->option('force') && ! $this->confirm('Rodar?', true)) {
            return self::SUCCESS;
        }

        $r = $provider->consultar('registradores/matric/lista', $params);
        $raw = $r->raw;
        $code = (int) ($raw['code'] ?? 0);

        $this->newLine();
        $this->line('status: '.$r->status.' | code: '.$code
            .' | billable: '.var_export($raw['header']['billable'] ?? null, true)
            .' | price: '.($raw['header']['price'] ?? '?'));
        $this->line('code_message: '.($raw['code_message'] ?? ''));
        $this->line('errors: '.json_encode($raw['errors'] ?? [], JSON_UNESCAPED_UNICODE));

        $caminho = $this->salvar($raw);
        if ($caminho !== null) {
            $this->line('raw salvo em: '.$caminho.' (sem credencial)');
        }

        // 🔴 A lista vem ANINHADA: `data[0].pedidos[]`, ao lado de `informacoes_conta`. Ler `data[]`
        // direto (como esta sonda fazia até 2026-08-12) devolve 1 "pedido" sem nenhum campo, e o
        // confronto contra o nosso registro acusa AUSENTE em tudo — conclusão invertida, num
        // relatório cuja função é decidir se um bloqueio pode ser liberado. Liberar bloqueio válido
        // faz a próxima venda voltar `620` FATURADA.
        $itens = (array) ($raw['data'][0]['pedidos'] ?? []);

        if ($itens === []) {
            $this->newLine();
            // `607`/`606` aqui é resultado ÚTIL, não fracasso: o slug está citado nos nossos
            // comentários mas o contrato nunca foi colado, então os params são presumidos. O erro
            // diz qual é a forma certa, por R$ 0,28.
            $this->line($code === 200
                ? '⏸️  `200` com `data` vazio: a conta não tem pedido listável, ou a lista exige '
                    .'filtro (período? matrícula?). Ver o raw salvo.'
                : '🔴 Sem `data`. Ler `errors` acima — se for parâmetro faltando, a resposta acabou '
                    .'de revelar a forma real do endpoint, que é o motivo deste probe existir.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->line('=== FORMA DE UM ITEM (chave: tipo/tamanho) ===');
        foreach ((array) $itens[0] as $chave => $valor) {
            $this->line(sprintf('   %-24s %s', $chave.':', $this->descrever($valor)));
        }

        $this->line('');
        $this->line('=== '.count($itens).' pedido(s) na conta ===');
        foreach ($itens as $i => $item) {
            $item = (array) $item;
            $this->line(sprintf(
                '%2d. pedido=%s matrícula=%s cartório=%s valor=%s data=%s',
                $i + 1,
                $item['protocolo'] ?? ($item['numero_pedido'] ?? '—'),
                $item['matricula'] ?? '—',
                $item['cartorio'] ?? '—',
                $item['valor_total'] ?? '—',
                $item['data'] ?? ($item['data_pedido'] ?? '—'),
            ));
        }

        $this->conferirContraNossoRegistro($itens, $registro);
        $this->conferirCertidao($itens);

        return self::SUCCESS;
    }

    /**
     * Confronta o que a ORIGEM sabe com o que o gate de venda acredita. Divergência dos dois lados
     * custa dinheiro: bloqueio nosso a mais recusa venda boa; a menos deixa passar a venda que a
     * origem vai recusar com `620` faturado.
     */
    private function conferirContraNossoRegistro(array $itens, RegistroPedidosCartorio $registro): void
    {
        $nossos = CartorioDocumentoPedido::query()
            ->where('documento', 'registradores_matricula')
            ->where('observado_em', '>=', now()->subDays($registro->janelaDias()))
            ->get();

        $this->newLine();
        $this->line('=== NOSSO REGISTRO vs PORTAL (janela de '.$registro->janelaDias().' dias) ===');

        $matriculasPortal = collect($itens)
            ->map(fn ($i) => ltrim(preg_replace('/\D/', '', (string) (((array) $i)['matricula'] ?? '')) ?: '', '0'))
            ->filter()
            ->all();

        foreach ($nossos as $linha) {
            $noPortal = in_array($linha->matricula, $matriculasPortal, true);
            $this->line(sprintf(
                '   matrícula %-10s cartório %-3s  nosso=%s  portal=%s%s',
                $linha->matricula,
                $linha->cartorio,
                $linha->origem,
                $noPortal ? 'presente' : 'AUSENTE',
                $noPortal ? '' : '   ← bloqueamos algo que o portal não lista',
            ));
        }

        if ($nossos->isEmpty()) {
            $this->line('   (nenhum bloqueio nosso vigente)');
        }

        $soNoPortal = array_diff($matriculasPortal, $nossos->pluck('matricula')->all());
        foreach ($soNoPortal as $m) {
            $this->line("   matrícula {$m} está no PORTAL e não no nosso registro "
                .'← venda passaria pelo gate e levaria 620 faturado');
        }
    }

    /** A pergunta que decide o desenho da certidão de inteiro teor. */
    private function conferirCertidao(array $itens): void
    {
        $temCertidao = collect($itens)->contains(function ($item) {
            $texto = mb_strtolower(json_encode((array) $item, JSON_UNESCAPED_UNICODE) ?: '');

            return str_contains($texto, 'certid') || str_contains($texto, 'inteiro teor');
        });

        $this->newLine();
        // FECHADO em 2026-08-12: com a certidão `P26080439871D` protocolada e vigente, esta lista
        // devolveu só os dois pedidos de `matric/*`. Os módulos do portal são estanques.
        $this->line($temCertidao
            ? '✅ Há sinal de CERTIDÃO nesta lista: `matric/lista` cobre `certid/*` também — '
                .'contraria a medição de 2026-08-12, registrar em docs/provedores/infosimples/.'
            : '🔴 Nenhum sinal de certidão — esperado. Medido em 2026-08-12 com um pedido de '
                .'`certid/*` VIGENTE na conta: `matric/lista` NÃO cobre a certidão. A idempotência '
                .'da certidão depende de estado nosso (`cartorio_documentos_pedidos`), não desta rota.');
    }

    private function descrever(mixed $valor): string
    {
        if (is_array($valor)) {
            return 'array('.count($valor).')';
        }

        $texto = (string) $valor;

        return strlen($texto) > 60
            ? 'string('.strlen($texto).') "'.mb_substr($texto, 0, 60).'…"'
            : 'string("'.$texto.'")';
    }

    private function salvar(array $raw): ?string
    {
        if ($this->option('nao-salvar')) {
            return null;
        }

        // A credencial não pode ir para o disco: o arquivo é feito para ser colado em doc e anexado
        // em conversa.
        unset($raw['_params'], $raw['params']);

        $caminho = trim((string) $this->option('salvar'))
            ?: 'probes/registradores-lista-'.now()->format('Ymd-His').'.json';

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
