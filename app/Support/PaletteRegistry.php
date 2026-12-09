<?php

namespace App\Support;

use App\Models\User;

/**
 * Registro estático de destinos da command palette (Ctrl+K).
 * Montado server-side: gates de admin e feature flags decididos AQUI —
 * nunca expor rota escondida pro front decidir.
 */
class PaletteRegistry
{
    /**
     * Todos os destinos conhecidos, SEM gate nenhum aplicado.
     *
     * Existe porque o rótulo de uma tela passou a ter dois consumidores: o Ctrl+K (que precisa
     * do gate) e o breadcrumb da topbar (que só precisa do NOME de onde o usuário já está).
     * Manter duas tabelas de "caminho → nome de tela" era garantir que uma envelhecesse — a
     * outra vive em `App\Support\Breadcrumb`, que lê daqui.
     *
     * A chave `gate` marca quem o `build()` derruba; quem só quer rótulo ignora o campo.
     *
     * @return list<array{label: string, href: string, grupo: string, keywords: list<string>, gate?: string}>
     */
    public static function catalogo(): array
    {
        $itens = [
            // Piloto administrativo: o `gate` permite apenas admin na própria conta. A
            // entrada precisa existir aqui porque este catálogo é a fonte única dos DOIS
            // consumidores — o Ctrl+K e o `Breadcrumb`, que lê o rótulo via `build()`. Sem ela a
            // tela não aparece na paleta e a topbar não tem nome para o assistente.
            ['label' => 'Clara · IA', 'href' => '/app/assistente', 'grupo' => 'Painel', 'keywords' => ['clara', 'assistente', 'ia', 'chat', 'pergunta', 'calcular custo', 'copiloto'], 'gate' => 'assistente'],
            ['label' => 'Dashboard', 'href' => '/app/dashboard', 'grupo' => 'Painel', 'keywords' => ['inicio', 'home', 'painel']],
            ['label' => 'Alertas', 'href' => '/app/alertas', 'grupo' => 'Painel', 'keywords' => ['avisos', 'notificacoes', 'prazos']],
            ['label' => 'Status dos serviços', 'href' => '/app/status', 'grupo' => 'Painel', 'keywords' => ['integracoes', 'disponibilidade']],
            ['label' => 'Notas Fiscais: Listagem', 'href' => '/app/notas', 'grupo' => 'Fiscal', 'keywords' => ['nf', 'nfe', 'documentos']],
            ['label' => 'Notas Fiscais: Dashboard', 'href' => '/app/notas/dashboard', 'grupo' => 'Fiscal', 'keywords' => ['graficos', 'cfop', 'tributario']],
            ['label' => 'Catálogo (EFD)', 'href' => '/app/catalogo', 'grupo' => 'Fiscal', 'keywords' => ['itens', 'produtos', 'ncm']],
            ['label' => 'Importar EFD', 'href' => '/app/importacao/efd', 'grupo' => 'Fiscal', 'keywords' => ['sped', 'upload', 'icms', 'pis', 'cofins']],
            ['label' => 'Importar XML', 'href' => '/app/importacao/xml', 'grupo' => 'Fiscal', 'keywords' => ['nfe', 'upload', 'zip']],
            ['label' => 'Histórico de importações', 'href' => '/app/importacao/historico', 'grupo' => 'Fiscal', 'keywords' => ['importacao', 'arquivos']],
            ['label' => 'Meus Arquivos', 'href' => '/app/arquivos', 'grupo' => 'Documentos', 'keywords' => ['upload', 'download', 'comprovantes', 'armazenamento', 'espaco']],
            ['label' => 'Clearance: Dashboard', 'href' => '/app/clearance/dashboard', 'grupo' => 'Fiscal', 'keywords' => ['sefaz', 'kpi']],
            ['label' => 'Clearance: Verificar Notas', 'href' => '/app/clearance/notas', 'grupo' => 'Fiscal', 'keywords' => ['validar', 'sefaz', 'situacao']],
            ['label' => 'BI Fiscal', 'href' => '/app/bi/dashboard', 'grupo' => 'Fiscal', 'keywords' => ['business intelligence', 'graficos', 'saldo']],
            ['label' => 'Catálogo de Itens (BI)', 'href' => '/app/bi/catalogo-itens', 'grupo' => 'Fiscal', 'keywords' => ['xml', 'efd', 'unificado', 'divergencia']],
            ['label' => 'Cruzamentos', 'href' => '/app/bi/cruzamentos', 'grupo' => 'Fiscal', 'keywords' => ['fornecedor', 'irregular', 'certidão']],
            ['label' => 'Resumo Fiscal', 'href' => '/app/resumo-fiscal', 'grupo' => 'Fiscal', 'keywords' => ['fechamento', 'apuracao', 'recolher']],
            // "Nova consulta" segue a virada do fluxo por alvo (ConsultaPorAlvo::entrada). O
            // catálogo continua sendo destino próprio: a tela antiga responde, e é ela que nomeia
            // a etapa de fontes na trilha do topo.
            ['label' => 'Nova consulta', 'href' => \App\Support\ConsultaPorAlvo::entrada(), 'grupo' => 'Consultas', 'keywords' => ['cnpj', 'cpf', 'cnd', 'certidao', 'compliance', 'consultar', 'alvo']],
            ...(\App\Support\ConsultaPorAlvo::liberada()
                ? [['label' => 'Catálogo de consultas', 'href' => '/app/consultas', 'grupo' => 'Consultas', 'keywords' => ['fontes', 'catalogo', 'preco', 'certidoes']]]
                : []),
            ['label' => 'Mensagens', 'href' => '/app/mensagens', 'grupo' => 'Escritório', 'keywords' => ['chat', 'conversas', 'equipe', 'geral', 'colegas']],
            ['label' => 'Tarefas', 'href' => '/app/tarefas', 'grupo' => 'Escritório', 'keywords' => ['delegar', 'tarefas', 'equipe', 'conversas', 'responsavel', 'entrega', 'revisao']],
            ['label' => 'Histórico de consultas', 'href' => '/app/consulta/historico', 'grupo' => 'Consultas', 'keywords' => ['lotes', 'resultados', 'comprovante', 'anteriores']],
            // Telas próprias do registro de imóveis (09/12/2026), cada uma com a trava da sua tela.
            ['label' => 'Certidões do imóvel', 'href' => '/app/consultas/certidoes-imovel', 'grupo' => 'Consultas', 'keywords' => ['onus', 'vintenaria', 'propriedade', 'situacao juridica', 'transcricao', 'penhor', 'usucapiao', 'cartorio', 'registro de imoveis', 'matricula'], 'gate' => 'onr_certidoes'],
            ['label' => 'Monitor registral', 'href' => '/app/consultas/monitor-registral', 'grupo' => 'Consultas', 'keywords' => ['monitorar matricula', 'acompanhar imovel', 'penhora', 'hipoteca', 'venda', 'cartorio', 'matricula'], 'gate' => 'onr_monitor'],
            ['label' => 'Pesquisa prévia no Brasil inteiro', 'href' => '/app/consultas/pesquisa-nacional', 'grupo' => 'Consultas', 'keywords' => ['imoveis', 'bens', 'cpf', 'cnpj', 'todos os estados', 'nacional', 'matriculas'], 'gate' => 'onr_nacional'],
            ['label' => 'Pesquisa qualificada de imóveis', 'href' => '/app/consultas/pesquisa-qualificada', 'grupo' => 'Consultas', 'keywords' => ['imoveis', 'bens', 'cpf', 'cnpj', 'onus', 'direito ativo', 'cartorios'], 'gate' => 'onr_qualificada'],
            ['label' => 'Protocolo eletrônico de títulos', 'href' => '/app/consultas/protocolo-eletronico', 'grupo' => 'Consultas', 'keywords' => ['e-protocolo', 'escritura', 'contrato', 'registrar', 'prenotacao', 'cartorio'], 'gate' => 'onr_eprotocolo'],
            ['label' => 'Certidão de cadeia dominial', 'href' => '/app/consultas/cadeia-dominial', 'grupo' => 'Consultas', 'keywords' => ['donos anteriores', 'proprietarios', 'historico do imovel', 'cartorio', 'matricula'], 'gate' => 'onr_cadeia'],
            // Uma entrada só desde 2026-08-17: `/app/monitoramento` é o painel, e a vitrine de
            // contratação saiu daqui de propósito enquanto espera a F2 (o toggle de recorrência na
            // revisão de `/app/consultas`). Anunciar `/contratar` no Ctrl+K seria oferecer a porta
            // que estamos fechando; quem já a conhece continua chegando pelo botão do painel.
            ['label' => 'Monitoramento', 'href' => '/app/monitoramento', 'grupo' => 'Consultas', 'keywords' => ['monitorar', 'recorrente', 'automatico', 'assinar', 'vigiar cnpj', 'monitorados', 'pausar', 'cancelar', 'assinatura', 'freio', 'limite de consumo']],
            ...(\App\Support\Monitoramento\RenovacaoCertidao::liberada()
                ? [['label' => 'Vencimentos de certidões', 'href' => '/app/consultas/vencimentos', 'grupo' => 'Consultas', 'keywords' => ['vencimento', 'validade', 'renovar', 'renovacao', 'certidao vencendo', 'certidoes vencidas']]]
                : []),
            ['label' => 'Score de Risco', 'href' => '/app/score-risco', 'grupo' => 'Fiscal', 'keywords' => ['risco', 'nota', 'rating']],
            ['label' => 'Relatórios de pessoa ou empresa', 'href' => '/app/relatorios', 'grupo' => 'Consultas', 'keywords' => ['relatorio', 'relatorios', 'dossie', 'due diligence', 'semaforo', 'risco', 'posso fazer negocio', 'pdf']],
            // O canvas responde "quem se liga a quem" — a pergunta é digitada como "sócio",
            // "grupo econômico" ou "laranja", quase nunca como "investigação".
            ['label' => 'Canvas de investigação', 'href' => '/app/investigacao', 'grupo' => 'Consultas', 'keywords' => ['investigacao', 'socio', 'socios', 'quadro societario', 'qsa', 'grupo economico', 'holding', 'rede', 'grafo', 'mapa', 'laranja', 'vinculo', 'participacao societaria', 'quem e socio']],
            // Acervo transversal do que já foi localizado. A busca nova começa no canvas.
            ['label' => 'Patrimônio localizado', 'href' => '/app/bens', 'grupo' => 'Consultas', 'keywords' => ['patrimonio', 'bens localizados', 'acervo patrimonial', 'imovel', 'penhora', 'execucao', 'marca', 'inpi', 'spu', 'sigef', 'valores a receber']],
            ['label' => 'Processos: Monitorados', 'href' => '/app/processos', 'grupo' => 'Processos', 'keywords' => ['movimentacao', 'andamento', 'processo judicial', 'intimacao', 'prazo', 'tribunal', 'cnj', 'monitorar processo', 'publicacao', 'despacho']],
            ['label' => 'Processos: Acervo', 'href' => '/app/processos/acervo', 'grupo' => 'Processos', 'keywords' => ['acervo', 'listagem de processos', 'por cliente', 'carteira', 'processos do cliente', 'todos os processos']],
            ['label' => 'Processos: Prazos', 'href' => '/app/prazos', 'grupo' => 'Processos', 'keywords' => ['prazo', 'agenda', 'audiencia', 'calendario', 'ics', 'google agenda', 'outlook', 'vencimento', 'pauta', 'compromisso']],
            ['label' => 'Processos: Vigilância', 'href' => '/app/vigilancia', 'grupo' => 'Processos', 'keywords' => ['vigilancia', 'processo novo', 'acao nova', 'citacao', 'revelia', 'vigiar cliente', 'parte contraria', 'novo processo']],
            ['label' => 'Processos: Radar', 'href' => '/app/processos/radar', 'grupo' => 'Processos', 'keywords' => ['radar', 'distribuicao', 'processo distribuido', 'captacao', 'tema', 'regiao', 'classe', 'assunto', 'comarca', 'recuperacao judicial'], 'gate' => 'radar'],
            ['label' => 'Monitoramento por OAB', 'href' => '/app/oab', 'grupo' => 'Consultas', 'keywords' => ['oab', 'intimacao', 'intimacoes', 'djen', 'diario', 'carteira', 'advogado', 'publicacao']],
            // Listagem única + atalho direto para cada calculadora. O palette ignora
            // o modal de propósito: quem digita Ctrl+K já sabe onde quer chegar.
            ['label' => 'Simulador de regimes tributários', 'href' => '/app/calculos/regimes-tributarios', 'grupo' => 'Consultas', 'keywords' => ['simples', 'presumido', 'real', 'tributario', 'regimes-tributarios', 'cbs', 'ibs']],
            ['label' => 'Cálculos', 'href' => '/app/calculos', 'grupo' => 'Consultas', 'keywords' => ['calculo judicial', 'calculadora', 'honorarios', 'correcao', 'juros', 'selic', 'tema810', 'advocacia', 'liquidacao', 'atualizar divida', 'custo', 'orcamento', 'salvos']],
            ['label' => 'Cumprimento de sentença', 'href' => '/app/atualizacao-judicial/novo?fluxo=sentenca', 'grupo' => 'Consultas', 'keywords' => ['calculo de sentenca', 'cumprimento', 'art 523', 'multa 10', 'execucao', 'condenacao', 'liquidacao', 'honorarios', 'juros', 'correcao']],
            ['label' => 'Atualizar um valor', 'href' => '/app/atualizacao-judicial/novo?fluxo=atualizacao', 'grupo' => 'Consultas', 'keywords' => ['atualizacao de debito', 'correcao monetaria', 'ipca', 'selic', 'atualizar divida', 'calculo judicial', 'tema810']],
            ['label' => 'Novo cálculo de custo de processo', 'href' => '/app/custo-processo/novo', 'grupo' => 'Consultas', 'keywords' => ['custo', 'orcamento', 'viabilidade', 'aceitar processo', 'quanto vou gastar', 'hora advogado', 'custas', 'escritorio', 'despesas', 'equipe', 'pericia', 'reembolsavel']],
            ['label' => 'Minha Empresa', 'href' => '/app/minha-empresa', 'grupo' => 'Cadastros', 'keywords' => ['empresa propria', 'cnpj']],
            ['label' => 'Clientes', 'href' => '/app/clientes', 'grupo' => 'Cadastros', 'keywords' => ['cadastro', 'carteira']],
            ['label' => 'Participantes', 'href' => '/app/participantes', 'grupo' => 'Cadastros', 'keywords' => ['fornecedores', 'contrapartes']],
            ['label' => 'Perfil', 'href' => '/app/perfil', 'grupo' => 'Conta', 'keywords' => ['senha', 'dados', 'email', 'minha conta']],
            ['label' => 'Notificações', 'href' => '/app/perfil/configuracoes', 'grupo' => 'Conta', 'keywords' => ['preferencias', 'configuracoes', 'email', 'resumo']],
            ['label' => 'Privacidade', 'href' => '/app/perfil/privacidade', 'grupo' => 'Conta', 'keywords' => ['lgpd', 'dados', 'exclusao']],
            ['label' => 'Suporte', 'href' => '/app/suporte', 'grupo' => 'Conta', 'keywords' => ['ajuda', 'whatsapp', 'contato']],
            ['label' => 'Planos', 'href' => '/app/planos', 'grupo' => 'Financeiro', 'keywords' => ['assinatura', 'upgrade', 'precos']],
            ['label' => 'Saldo', 'href' => '/app/saldo', 'grupo' => 'Financeiro', 'keywords' => ['creditos', 'recarga', 'extrato']],
            ['label' => 'Solicitar trial', 'href' => '/app/ganhe-saldo', 'grupo' => 'Financeiro', 'keywords' => ['bonus', 'saldo gratis', 'formulario', 'teste']],
            ['label' => 'Consumo e benefícios', 'href' => '/app/faixa-comercial', 'grupo' => 'Financeiro', 'keywords' => ['preco', 'desconto', 'extrato', 'faixa comercial', 'consumo']],
        ];

        $itens[] = ['label' => 'Clearance: Buscar Notas', 'href' => '/app/clearance/buscar', 'grupo' => 'Fiscal', 'keywords' => ['chave', 'avulsa'], 'gate' => 'clearance_busca'];
        $itens[] = ['label' => 'Equipe', 'href' => '/app/perfil/equipe', 'grupo' => 'Conta', 'keywords' => ['membros', 'convite', 'papel', 'colaborador', 'assento', 'acessos', 'permissao'], 'gate' => 'equipe'];
        // Mesmo gate da aba: entra no catálogo também porque é dele que a topbar e a TRILHA
        // tiram o nome da tela — destino ausente aqui aparece na auditoria como caminho cru.
        $itens[] = ['label' => 'Atividade da equipe', 'href' => '/app/perfil/equipe/atividade', 'grupo' => 'Conta', 'keywords' => ['trilha', 'auditoria', 'log', 'historico', 'acesso', 'quem fez', 'download'], 'gate' => 'equipe'];
        // Aba "API e consumo" de Minha conta. Mesmo gate da aba e do controller: dono com
        // assinatura ativa Pro ou superior (Essencial não tem `api_tokens`). Também nomeia a
        // trilha da topbar.
        $itens[] = ['label' => 'API e consumo', 'href' => '/app/apis/tokens', 'grupo' => 'Conta', 'keywords' => ['token', 'integracao', 'bearer', 'webhook', 'chave', 'consumo', 'credencial'], 'gate' => 'dono_api'];

        // Painel de marketing: gate próprio (`perfil = marketing`, com o admin herdando). Entra no
        // catálogo também porque é dele que a TRILHA da topbar tira o nome da tela — sem esta
        // linha, /app/marketing aparecia como "Dashboard" na trilha de quem começa o dia nela.
        $itens[] = ['label' => 'Marketing: Clientes novos', 'href' => '/app/marketing', 'grupo' => 'Marketing', 'keywords' => ['lead', 'cadastro', 'novo cliente', 'contato', 'whatsapp', 'prospeccao'], 'gate' => 'marketing'];
        $itens[] = ['label' => 'Marketing: Funil', 'href' => '/app/marketing/funil', 'grupo' => 'Marketing', 'keywords' => ['funil', 'conversao', 'origem', 'persona', 'metrica', 'lead'], 'gate' => 'marketing'];

        $itens[] = ['label' => 'Admin: Visão Geral', 'href' => '/app/admin', 'grupo' => 'Admin', 'keywords' => ['console', 'analytics'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Usuários', 'href' => '/app/admin/usuarios', 'grupo' => 'Admin', 'keywords' => ['console', 'contas'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Comercial', 'href' => '/app/admin/comercial', 'grupo' => 'Admin', 'keywords' => ['precos', 'parametros', 'override'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Planos', 'href' => '/app/admin/planos', 'grupo' => 'Admin', 'keywords' => ['assinatura', 'subscription plans', 'capabilities', 'limites'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Preço por fonte', 'href' => '/app/admin/fontes', 'grupo' => 'Admin', 'keywords' => ['fonte precos', 'a la carte', 'consulta', 'ativar'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Tempo por fonte', 'href' => '/app/admin/fontes/tempos', 'grupo' => 'Admin', 'keywords' => ['tempo', 'demora', 'latencia', 'mediana', 'fonte'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Acordos personalizados', 'href' => '/app/admin/acordos', 'grupo' => 'Admin', 'keywords' => ['acordo', 'cortesia', 'negociado', 'personalizado', 'concessao'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Kits de consulta', 'href' => '/app/admin/kits', 'grupo' => 'Admin', 'keywords' => ['combo', 'desconto', 'vitrine', 'segmentado'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Perguntas e pautas', 'href' => '/app/admin/perguntas', 'grupo' => 'Admin', 'keywords' => ['pergunta', 'pauta', 'intencao', 'roteiro', 'cobertura'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Consultas penduradas', 'href' => '/app/admin/pendencias-fontes', 'grupo' => 'Admin', 'keywords' => ['pendencia', 'retido', 'estorno', 'reteste', 'fila'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Quarentena de certidões', 'href' => '/app/admin/certidoes-quarentena', 'grupo' => 'Admin', 'keywords' => ['email', 'anexo', 'casar', 'imap', 'advocacia'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Bases locais', 'href' => '/app/admin/bases-locais', 'grupo' => 'Admin', 'keywords' => ['dump', 'pgfn', 'divida ativa', 'receita', 'socios', 'carga', 'dados abertos'], 'gate' => 'admin'];
        $itens[] = ['label' => 'Admin: Novidades', 'href' => '/app/admin/novidades', 'grupo' => 'Admin', 'keywords' => ['changelog', 'release', 'anuncio', 'lancamento', 'foguete'], 'gate' => 'admin'];

        // Inbox de WhatsApp: gate próprio (`User::podeAcessarWhatsapp()`), não é só admin/marketing
        // — o dono pode liberar pessoa a pessoa via `whatsapp_agentes`.
        $itens[] = ['label' => 'WhatsApp', 'href' => '/app/whatsapp', 'grupo' => 'Marketing', 'keywords' => ['chat', 'conversa', 'mensagem', 'atendimento', 'evolution'], 'gate' => 'whatsapp'];

        // Destinos internos vêm da mesma árvore da sidebar, com gates por folha.
        $itens = array_values(array_filter($itens, fn ($i) => ! str_starts_with($i['href'], '/app/admin') && ! str_starts_with($i['href'], '/app/marketing') && $i['href'] !== '/app/whatsapp'));
        foreach (AdminNav::grupos() as $grupo) {
            foreach ([$grupo['href'] => $grupo['rotulo']] + collect($grupo['filhos'])->mapWithKeys(fn ($f) => [$f[1] => $f[0]])->all() as $href => $label) {
                $gate = str_starts_with($href, '/app/whatsapp') ? 'whatsapp' : (str_starts_with($href, '/app/marketing') ? 'marketing' : 'admin');
                $itens[] = ['label' => $label, 'href' => $href, 'grupo' => $grupo['rotulo'], 'keywords' => ['console'], 'gate' => $gate];
            }
        }

        return $itens;
    }

    /** @return list<array{label: string, href: string, grupo: string, keywords: list<string>}> */
    public static function build(?User $user): array
    {
        $itens = array_filter(self::catalogo(), fn (array $item): bool => match ($item['gate'] ?? null) {
            // Mesmo gate da sidebar: a aba de equipe aborta 403 pra quem não gere a conta, então o
            // palette não pode oferecer o destino.
            'equipe' => app()->bound(\App\Support\AccountContext::class)
                && app(\App\Support\AccountContext::class)->canManageTeam(),
            // Mesmo gate da aba e do controller: dono + assinatura ativa Essencial ou acima.
            'dono_api' => app()->bound(\App\Support\AccountContext::class)
                && app(\App\Support\AccountContext::class)->isOwner()
                && \App\Support\AcessoApi::liberado(app(\App\Support\AccountContext::class)->account()),
            // Mesmo gate da rota, de cada ferramenta e do item da sidebar: ator real id 1.
            'assistente' => \App\Services\Assistente\AcessoAssistente::permitido(request()),
            'clearance_busca' => (bool) config('clearance.busca_avulsa.habilitada'),
            // Mesmas travas das telas do registro de imóveis (o controller de cada uma responde 404 fora delas).
            'onr_certidoes' => \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido::habilitadaPara($user),
            'onr_monitor' => \App\Services\Consultas\Cartorio\MonitorRegistral::habilitadaPara($user),
            'onr_nacional' => \App\Services\Consultas\Cartorio\PesquisaNacional::habilitadaPara($user),
            'onr_qualificada' => \App\Services\Consultas\Cartorio\PesquisaQualificada::habilitadaPara($user),
            'onr_eprotocolo' => \App\Services\Consultas\Cartorio\EProtocolo::habilitadaPara($user),
            'onr_cadeia' => \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::habilitada(),
            'admin' => (bool) $user?->is_admin,
            // Mesmo gate da tela, da aba e da sidebar: abrir para cliente é mudar só lá.
            'radar' => \App\Services\Monitoramento\RadarDistribuicaoService::liberadoPara($user),
            'marketing' => (bool) $user?->podeAcessarMarketing(),
            'whatsapp' => (bool) $user?->podeAcessarWhatsapp(),
            default => true,
        });

        // Mesmo gate da sidebar: destino bloqueado pelo EnforceAccountAccess não pode ser
        // oferecido aqui — o Ctrl+K é atalho de navegação, não porta lateral para o 403.
        // (`/app/perfil/*` e `/app/admin/*` não têm módulo, então atravessam sem efeito.)
        $itens = self::filtrarPorModulo(array_values($itens));

        // `gate` é detalhe interno do registro: o front recebe só o que ele usa.
        return array_values(array_map(function (array $item): array {
            unset($item['gate']);

            return $item;
        }, $itens));
    }

    /**
     * Remove os destinos que o EnforceAccountAccess barraria para este acesso.
     * Fora do contexto de conta (fluxo legado) nada é filtrado.
     *
     * @param  list<array{label: string, href: string, grupo: string, keywords: list<string>}>  $itens
     * @return list<array{label: string, href: string, grupo: string, keywords: list<string>}>
     */
    private static function filtrarPorModulo(array $itens): array
    {
        if (! app()->bound(\App\Support\AccountContext::class)) {
            return $itens;
        }

        $contexto = app(\App\Support\AccountContext::class);

        return array_values(array_filter($itens, function (array $item) use ($contexto): bool {
            // Basta UM dos módulos que alcançam o destino (ModuloRotas::MODULOS_ALTERNATIVOS).
            $modulos = ModuloRotas::modulosParaCaminho($item['href']);

            if ($modulos !== [] && array_filter($modulos, fn ($m) => $contexto->permits($m)) === []) {
                return false;
            }

            // Cobrança não tem módulo: é exclusiva do dono.
            $cobranca = ['/app/planos', '/app/saldo', '/app/faixa-comercial', '/app/checkout', '/app/ganhe-saldo'];
            if (in_array($item['href'], $cobranca, true) && ! $contexto->isOwner()) {
                return false;
            }

            // Dados e certificado da conta exigem gestão, igual à sidebar.
            return ! ($item['href'] === '/app/minha-empresa' && ! $contexto->canManageTeam());
        }));
    }
}
