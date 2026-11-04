<?php

namespace App\Services\Rpa;

use App\Support\Rpa\CatalogoSessoes;
use Symfony\Component\Yaml\Yaml;

/**
 * Auditor dos seis invariantes do padrão de alocação da frota de RPA — o "dente 2" da análise de
 * 03/11/2026 (docs/plataforma/rpa/organizacao-da-frota.md §3 e §5).
 *
 * Por que existe: o padrão de alocação está escrito, e a frota divergiu dele em silêncio de
 * qualquer forma — perfil de 2,2 G em `/tmp`, quatro contêineres fora do compose com
 * `restart: no`, dois donos no mesmo perfil e rascunho de produção fora do repositório. Documento
 * sozinho apodrece; o que faz a regra valer é alguém conferindo, de hora em hora, sem opinião.
 *
 * 🔴 **A distinção que esta classe existe para preservar é FALHA × SEM PROVA.** Inventário
 * atrasado não quer dizer Chrome morto (quer dizer que o timer do host parou), e ausência do
 * inventário da frota não quer dizer contêiner fora do compose. Acusar nos dois casos ensina a
 * operação a ignorar o auditor, que é como um alarme morre — a mesma lição da invariante 1 do
 * diretório (três estados, nunca dois).
 *
 * 🔴 **O `app-1` não tem socket do Docker**, de propósito. Então o auditor NÃO enxerga contêiner:
 * o que ele tem é o inventário de Chromes gravado de dentro do `rpa-1`
 * ({@see InventarioChromes}), o inventário da frota gravado pelo host
 * ({@see InventarioFrota}, por `scripts/rpa/rpa-frota-inventario.sh`) e o {@see CatalogoSessoes}.
 * O que falta vira SEM PROVA, nunca silêncio.
 *
 * 🔴 **E o auditor roda ONDE O REPOSITÓRIO NÃO ESTÁ.** Medido na primeira corrida real, 03/11/2026:
 * o `app-1` monta `app/`, `config/`, `routes/`, `resources/`, `database/` e `public/*`, mas **não**
 * monta `docker/rpa/{ferramentas,src,testes}` nem o `docker-compose.yml`. Lendo os dois do disco,
 * a primeira versão acusou 33 scripts "fora do repositório" e os 10 contêineres "fora do compose" —
 * todos falsos: faltavam os arquivos de REFERÊNCIA, não a conformidade da frota. Por isso o índice
 * do repositório e a lista de serviços do compose vêm no `frota.json`, colhidos pelo host, com o
 * disco local só como alternativa de desenvolvimento — e, sem nenhum dos dois, o veredito é SEM
 * PROVA. Alarme que acusa tudo é alarme que se desliga.
 */
class AuditorFrota
{
    /** Perfil em `/tmp` sem rótulo no catálogo: abaixo disto ainda pode ser tarefa em voo. */
    public const IDADE_DESCARTAVEL_S = 7200;

    public const VOLUME_CANONICO = '/estado/';

    public function __construct(
        private readonly InventarioChromes $inventario,
        private readonly InventarioFrota $frota,
        private readonly JuntasSessaoVigia $vigia,
    ) {}

    /** @return array{achados: list<array<string, mixed>>, sem_prova: list<array<string, mixed>>, resumo: array{falhas: int, sem_prova: int}} */
    public function auditar(): array
    {
        return self::avaliar([
            'inventario' => $this->inventario->ler(),
            'frota' => $this->frota->ler(),
            'servicos_compose' => self::servicosDoCompose(),
            'chromes_catalogados' => CatalogoSessoes::chromes(),
            'sinais_vigiados' => JuntasSessaoVigia::catalogo(),
            'mapa_venda' => $this->vigia->mapaVenda(),
            'repo' => self::md5DoRepositorio(),
            'agora' => now()->toIso8601String(),
        ]);
    }

    /**
     * Avalia os invariantes sobre dados já colhidos — sem I/O, para que cada regra tenha teste.
     *
     * @return array{achados: list<array<string, mixed>>, sem_prova: list<array<string, mixed>>, resumo: array{falhas: int, sem_prova: int}}
     */
    public static function avaliar(array $dados): array
    {
        $achados = [];
        $semProva = [];

        $inventario = (array) ($dados['inventario'] ?? []);
        $frota = (array) ($dados['frota'] ?? []);
        $agora = strtotime((string) ($dados['agora'] ?? 'now')) ?: time();
        $catalogados = (array) ($dados['chromes_catalogados'] ?? []);
        $perfisCatalogados = [];
        foreach ($catalogados as $chrome) {
            $perfisCatalogados[(string) ($chrome['perfil'] ?? '')] = (string) ($chrome['rotulo'] ?? '');
        }

        $temInventario = ($inventario['chromes'] ?? null) !== null && ! ($inventario['atrasado'] ?? true);

        if (! $temInventario) {
            $motivo = ($inventario['atrasado'] ?? true)
                ? 'inventário de Chromes atrasado ou ausente (o timer do host grava de 2 em 2 min)'
                : 'inventário de Chromes vazio';

            foreach (['perfil_em_volume', 'um_perfil_um_dono', 'chrome_catalogado_ausente', 'perfil_sem_rotulo'] as $invariante) {
                $semProva[] = self::nota(1, $invariante, 'sem_prova', 'inventario/chromes.json', $motivo);
            }
        } else {
            $chromes = array_values((array) $inventario['chromes']);

            // Regra 1 — perfil logado mora em volume nomeado. `/tmp` só para perfil descartável de
            // tarefa: se o catálogo conhece o perfil, ele não é descartável por definição; se não
            // conhece, idade acima de 2 h diz que também não é (tarefa não vive horas).
            foreach ($chromes as $chrome) {
                $perfil = (string) ($chrome['perfil'] ?? '');

                if ($perfil === '' || str_starts_with($perfil, self::VOLUME_CANONICO)) {
                    continue;
                }

                $rotulo = $perfisCatalogados[$perfil] ?? null;
                $idade = $agora - (strtotime((string) ($chrome['desde'] ?? '')) ?: $agora);

                if ($rotulo === null && $idade < self::IDADE_DESCARTAVEL_S) {
                    continue;
                }

                $achados[] = self::nota(1, 'perfil_em_volume', 'falha', $perfil, $rotulo !== null
                    ? "o Chrome `{$rotulo}` está catalogado e seu perfil não está em ".self::VOLUME_CANONICO.'chromes/<rótulo>/perfil: morre em qualquer recreate'
                    : 'perfil fora do volume há '.intdiv($idade, 3600).' h e sem rótulo no catálogo: ou vira sessão catalogada, ou é lixo de tarefa que não morreu');
            }

            // Regra 2 — um perfil, um Chrome, um dono. O Chrome protege o perfil com
            // `SingletonLock` justamente porque dois processos no mesmo diretório corrompem
            // cookies; é "a sessão caiu sozinha" sem causa aparente.
            foreach (self::agrupar($chromes, fn ($c) => (string) ($c['perfil'] ?? '')) as $perfil => $donos) {
                if (count($donos) < 2) {
                    continue;
                }

                $displays = implode(', ', array_map(fn ($c) => (string) ($c['display'] ?? '?'), $donos));
                $achados[] = self::nota(2, 'um_perfil_um_dono', 'falha', $perfil,
                    count($donos).' Chromes vivos no mesmo perfil (displays '.$displays.'): corrompe cookie e histórico');
            }

            // Regra 5 — o rótulo é a identidade. Catalogado sem processo é sessão que o painel
            // promete e não existe; processo sem rótulo é sessão que não pode sustentar venda
            // (rito 1: sessão que não está no catálogo não existe).
            $perfisVivos = array_map(fn ($c) => (string) ($c['perfil'] ?? ''), $chromes);

            foreach ($perfisCatalogados as $perfil => $rotulo) {
                if (! in_array($perfil, $perfisVivos, true)) {
                    $achados[] = self::nota(5, 'chrome_catalogado_ausente', 'falha', $rotulo,
                        "o catálogo diz que `{$perfil}` segura sessão, e não há Chrome vivo nele");
                }
            }

            foreach ($chromes as $chrome) {
                $perfil = (string) ($chrome['perfil'] ?? '');

                if ($perfil === '' || isset($perfisCatalogados[$perfil]) || ! str_starts_with($perfil, self::VOLUME_CANONICO)) {
                    continue;
                }

                $achados[] = self::nota(5, 'perfil_sem_rotulo', 'falha', $perfil,
                    'Chrome vivo em volume, sem linha no CatalogoSessoes: nenhuma fonte pode depender dele');
            }
        }

        if ($frota === []) {
            foreach (['container_no_compose', 'container_reinicia_sozinho', 'codigo_fora_do_repo', 'codigo_divergente_do_repo'] as $invariante) {
                $semProva[] = self::nota(3, $invariante, 'sem_prova', 'inventario/frota.json',
                    'o app-1 não tem socket do Docker; rode `scripts/rpa/rpa-frota-inventario.sh` no host');
            }
        } else {
            $conteineres = array_values((array) ($frota['conteineres'] ?? []));

            // O host colhe a lista de serviços junto com os contêineres, porque é lá que o
            // `docker-compose.yml` existe; o disco local serve para desenvolvimento.
            $servicos = array_map('strval', (array) ($frota['servicos_compose'] ?? $dados['servicos_compose'] ?? []));

            // Regra 3 — contêiner nasce no compose, com `restart: unless-stopped`. Contêiner à mão
            // não volta de um reboot, não aparece em `docker compose ps` e não tem receita
            // versionada: a procura vai olhar o compose e não vai achar por quê.
            if ($servicos === []) {
                $semProva[] = self::nota(3, 'container_no_compose', 'sem_prova', 'docker-compose.yml',
                    'a lista de serviços do compose não chegou: sem ela, todo contêiner pareceria estar fora dele');
            }

            foreach ($conteineres as $c) {
                $nome = (string) ($c['nome'] ?? '?');
                $servico = $c['servico'] ?? null;

                if ($servicos !== [] && (! is_string($servico) || $servico === '' || ! in_array($servico, $servicos, true))) {
                    $achados[] = self::nota(3, 'container_no_compose', 'falha', $nome, is_string($servico) && $servico !== ''
                        ? "declara o serviço `{$servico}`, que não existe no docker-compose.yml"
                        : 'criado à mão, fora do compose: não volta de um reboot do host e não tem receita versionada');
                }

                if ((string) ($c['restart'] ?? '') !== 'unless-stopped') {
                    $achados[] = self::nota(3, 'container_reinicia_sozinho', 'falha', $nome,
                        'política de restart é `'.((string) ($c['restart'] ?? '?')).'`, não `unless-stopped`: um reboot o deixa parado');
                }
            }

            foreach (self::agrupar($conteineres, null, 'perfis') as $perfil => $donos) {
                // 🔴 **Sidecar não é dois donos** (medido 03/11/2026). Contêiner que compartilha o
                // namespace de PID ou de rede de outro não abre um segundo Chrome: ele DIRIGE o
                // primeiro por CDP em `127.0.0.1` — é o padrão certo para navegador que não se pode
                // relançar, e é como o `rpa-ccc-atendente-central` fala com o Chrome que o humano
                // abriu no `rpa-humano-ccc`. A análise de 03/11 tinha lido isso como "corrida
                // esperando acontecer" e a correção proposta (separá-los) quebraria o CDP.
                //
                // Dois donos de verdade é dois PROCESSOS Chrome no mesmo diretório de perfil, e
                // disso quem sabe é o inventário de Chromes — a regra 2 do lado de cima.
                $independentes = array_values(array_filter(
                    $donos,
                    fn ($c) => ! self::ehSidecarDe($c, $donos),
                ));

                if (count($independentes) < 2) {
                    continue;
                }

                $nomes = implode(', ', array_map(fn ($c) => (string) ($c['nome'] ?? '?'), $independentes));
                $achados[] = self::nota(2, 'um_perfil_um_dono', 'falha', (string) $perfil,
                    'montado por '.count($independentes).' contêineres INDEPENDENTES ('.$nomes.'): dois donos no mesmo perfil é defeito, não arranjo');
            }

            // Regra 4 — código que roda em produção está no repositório. Divergente é PIOR que
            // ausente: a cópia versionada parece cobrir o que não cobre.
            $repo = (array) ($frota['repo'] ?? $dados['repo'] ?? []);

            if ($repo === []) {
                foreach (['codigo_fora_do_repo', 'codigo_divergente_do_repo'] as $invariante) {
                    $semProva[] = self::nota(4, $invariante, 'sem_prova', 'docker/rpa/**/*.mjs',
                        'o índice md5 do repositório não chegou: sem ele, todo script de produção pareceria fora do git');
                }
            }

            foreach ($repo === [] ? [] : array_values((array) ($frota['scripts'] ?? [])) as $script) {
                $caminho = (string) ($script['caminho'] ?? '');
                $nome = basename($caminho);
                $md5 = (string) ($script['md5'] ?? '');

                if ($caminho === '') {
                    continue;
                }

                if (! array_key_exists($nome, $repo)) {
                    $achados[] = self::nota(4, 'codigo_fora_do_repo', 'falha', $caminho,
                        'roda em produção e não existe em docker/rpa/: o próximo build o apaga');

                    continue;
                }

                if ($md5 !== '' && $md5 !== (string) $repo[$nome]) {
                    $achados[] = self::nota(4, 'codigo_divergente_do_repo', 'falha', $caminho,
                        "conteúdo diverge de docker/rpa/.../{$nome}: a cópia versionada parece cobrir o que não cobre");
                }
            }
        }

        // Regra 6 — sessão sem prova de vida fecha a porta de venda sozinha. Quem fecha é a
        // PortaDeVendaSessoes; aqui se confere o degrau anterior: se o sinal de que a fonte
        // depende não é vigiado por ninguém, não existe prova a produzir, e a porta nunca fecha.
        $vigiados = array_keys((array) ($dados['sinais_vigiados'] ?? []));

        foreach ((array) ($dados['mapa_venda'] ?? []) as $fonte => $sinais) {
            $orfaos = array_values(array_diff(array_map('strval', (array) $sinais), $vigiados));

            if ($orfaos !== []) {
                $achados[] = self::nota(6, 'venda_sem_vigia', 'falha', (string) $fonte,
                    'depende do sinal '.implode(', ', $orfaos).', que não está no catálogo do vigia: a porta de venda nunca fecha por ele');
            }
        }

        return [
            'achados' => $achados,
            'sem_prova' => $semProva,
            'resumo' => ['falhas' => count($achados), 'sem_prova' => count($semProva)],
        ];
    }

    /**
     * Assinatura do conjunto de achados: `invariante|alvo`, ordenada, **sem o detalhe**.
     *
     * Sem o detalhe de propósito: reescrever a frase de um achado não é fato novo na frota, e faria
     * o aviso disparar por mudança nossa de texto.
     *
     * @param  list<array<string, mixed>>  $achados
     * @return list<string>
     */
    public static function assinatura(array $achados): array
    {
        $chaves = array_map(fn ($a) => ((string) ($a['invariante'] ?? '')).'|'.((string) ($a['alvo'] ?? '')), $achados);
        $chaves = array_values(array_unique($chaves));
        sort($chaves);

        return $chaves;
    }

    /**
     * Achados que não estavam na leitura anterior — o único gatilho de aviso.
     *
     * 🔴 **O aviso é da MUDANÇA, não do estado.** A frota carrega violações estruturais que só saem
     * com janela (contêiner fora do compose, perfil em `/tmp`): repetir as mesmas todo dia treina o
     * leitor a apagar o aviso, e a próxima passa batida. Achado que SUMIU também não avisa — quem
     * conta a melhora é o relatório, não o plantão.
     *
     * @param  list<array<string, mixed>>  $achados
     * @param  list<string>  $anterior  assinatura da leitura passada
     * @return list<array<string, mixed>>
     */
    public static function novos(array $achados, array $anterior): array
    {
        return array_values(array_filter(
            $achados,
            fn ($a) => ! in_array(((string) ($a['invariante'] ?? '')).'|'.((string) ($a['alvo'] ?? '')), $anterior, true),
        ));
    }

    /** Serviços declarados no `docker-compose.yml` — arquivo de edição coordenada, só leitura aqui. */
    public static function servicosDoCompose(): array
    {
        $caminho = base_path('docker-compose.yml');

        if (! is_file($caminho)) {
            return [];
        }

        try {
            $yaml = Yaml::parseFile($caminho);
        } catch (\Throwable) {
            return [];
        }

        return array_keys((array) ($yaml['services'] ?? []));
    }

    /**
     * md5 de cada `.mjs` versionado em `docker/rpa/`, por NOME de arquivo.
     *
     * Por nome, e não por caminho, porque o arquivo chega ao contêiner por `docker cp` para
     * `/app/<nome>.mjs` (é o que `tjto-atendente.sh` faz): o caminho de execução nunca bate com o
     * do repositório, e exigir que batesse acusaria a frota inteira.
     *
     * @return array<string, string>
     */
    public static function md5DoRepositorio(): array
    {
        $md5 = [];

        foreach ((array) glob(base_path('docker/rpa/{ferramentas,src,src/*,testes}/*.mjs'), GLOB_BRACE) as $arquivo) {
            $md5[basename($arquivo)] = (string) md5_file($arquivo);
        }

        return $md5;
    }

    /**
     * Contêiner que compartilha namespace de PID ou de rede com OUTRO do mesmo grupo.
     *
     * @param  array<string, mixed>  $candidato
     * @param  list<array<string, mixed>>  $grupo
     */
    private static function ehSidecarDe(array $candidato, array $grupo): bool
    {
        $hospedeiro = (string) ($candidato['pid_de'] ?? $candidato['rede_de'] ?? '');

        if ($hospedeiro === '') {
            return false;
        }

        foreach ($grupo as $outro) {
            if ((string) ($outro['nome'] ?? '') === $hospedeiro) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $itens
     * @return array<string, list<array<string, mixed>>>
     */
    private static function agrupar(array $itens, ?callable $chave, ?string $lista = null): array
    {
        $grupos = [];

        foreach ($itens as $item) {
            $valores = $lista !== null ? array_map('strval', (array) ($item[$lista] ?? [])) : [$chave($item)];

            foreach ($valores as $valor) {
                if ($valor === '') {
                    continue;
                }

                $grupos[$valor][] = $item;
            }
        }

        return $grupos;
    }

    /** @return array<string, mixed> */
    private static function nota(int $regra, string $invariante, string $gravidade, string $alvo, string $detalhe): array
    {
        return compact('regra', 'invariante', 'gravidade', 'alvo', 'detalhe');
    }
}
