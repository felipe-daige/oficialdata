@php
    /**
     * llms.txt — resumo do produto para modelos de linguagem (convenção llmstxt.org).
     *
     * As três verticais saem de VerticaisSolucoes (mesma fonte que rota, sitemap, header e o hub
     * de /solucoes) e os números do teste saem de config/trial.php. Nada aqui é digitado à mão
     * duas vezes: este arquivo é lido por robô, e um dado desatualizado aqui vira resposta errada
     * de LLM sobre o produto, sem ninguém perceber.
     */
    $marca = \App\Support\Marca::nome();
    $base = \App\Support\Marca::url();
    $verticais = \App\Support\Landing\VerticaisSolucoes::all();
    $trialSaldo = number_format(\App\Support\TrialOferta::maximo(), 0, ',', '.');
    $trialDias = (int) config('trial.validade_dias');
    // Escada 2026-10 (docs/comercial/precos-planos/escada-2026-10.md §5): preço e cota de cada
    // plano saem de `SubscriptionPlan::allActive()`, como na /precos — nunca de literal.
    $fmtN = fn ($n) => number_format((int) $n, 0, ',', '.');
    $planosPagos = \App\Models\SubscriptionPlan::allActive()
        // Só a escada jurídica: os planos Investigação têm outra cota e saíam como "0 consultas".
        ->reject(fn ($p) => in_array($p->codigo, ['free', 'enterprise'], true) || $p->categoria() !== \App\Models\SubscriptionPlan::CATEGORIA_JURIDICO)
        ->values();
@endphp
# {{ $marca }}

> Plataforma brasileira (pt-BR) para consultas de CPF/CNPJ, investigação de pessoas e empresas,
> monitoramento processual, cálculos judiciais, relatórios e organização do escritório. Reúne
> clientes, tarefas, conversas da equipe, documentos e informações fiscais, processuais e patrimoniais.
> Site oficial: {{ $base }}

## Identificação

- Nome da plataforma: {{ $marca }}. Plataforma privada e independente, não é órgão público.
- [Sobre a {{ $marca }}]({{ $base }}/sobre): identidade, públicos, funcionamento, limites e contato.
- Idioma: português brasileiro. Mercado atendido: Brasil.
- Fontes oficiais são consultadas diretamente ou por provedores de integração; não representam vínculo institucional com os órgãos.

## Modelo comercial

- **Planos para advogados, imobiliárias e contadores**: processos, certidões e consultas num lugar só. Todo plano pago traz monitoramento de processos ilimitado pela sua OAB, cálculos judiciais ilimitados e {{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'cota diária de consultas e certidões' : 'cota única de consultas ordinárias e certidões' }}, além de combinações semanais de monitoramento de partes. Integração por API a partir do Profissional. Preços e cobertura vigentes: [Preços]({{ $base }}/precos).
- **Gratuito**: sem mensalidade, paga só o que usar, consulta a partir de R$ {{ number_format(\App\Support\Planos\ValorAvulsoEquivalente::PRECO_CONSULTA, 2, ',', '.') }}.
@foreach ($planosPagos as $p)
@php($c = $p->capabilities ?? [])
- **{{ $p->nome }}**, R$ {{ $fmtN($p->preco_mensal_centavos / 100) }}/mês: {{ $fmtN($c['oabs_monitoradas'] ?? 0) }} {{ (int) ($c['oabs_monitoradas'] ?? 0) === 1 ? 'OAB' : 'OABs' }}, {{ \App\Support\Planos\EscadaPlanos::diaria($c) ? $fmtN($c['consultas_inclusas_dia']).' consultas gratuitas/dia' : $fmtN($c['consultas_inclusas_mes'] ?? 0).' consultas ordinárias/mês' }} (incluindo certidões), {{ $fmtN($c['partes_inclusas'] ?? 0) }} combinações semanais de partes, {{ $p->assentos_inclusos >= 9999 ? 'usuários ilimitados' : $fmtN($p->assentos_inclusos).' '.((int) $p->assentos_inclusos === 1 ? 'usuário' : 'usuários') }}{{ ($c['reunioes'] ?? false) ? ' e reuniões ilimitadas com o time' : '' }}.
@endforeach
- Fora da cota, o consumo é debitado do **saldo pré-pago em reais**, com o preço mostrado antes de executar.
- Conta nova é **gratuita, sem cartão, sem saldo e sem trial automático**. Após responder o formulário, o administrador pode aprovar **trial do plano {{ \App\Support\TrialOferta::plano() }} de {{ $trialDias }} dias**, com os benefícios desse plano. O prazo começa na aprovação; nenhum saldo é concedido.
- Preço, disponibilidade e condições são apresentados antes da execução. Falhas operacionais elegíveis geram estorno conforme a fonte e os termos de uso; resultado negativo válido não equivale a falha.

## Três operações na mesma plataforma

@foreach ($verticais as $v)
### {{ $v['card_titulo'] }}, [{{ $base }}/solucoes/{{ $v['slug'] }}]({{ $base }}/solucoes/{{ $v['slug'] }})

{{ $v['card_resumo'] }}

Recursos: {{ implode(' · ', $v['card_itens']) }}

@endforeach
## Ferramentas e disponibilidade

@foreach (\App\Support\Landing\FerramentasPublicas::all() as $slugFerramenta => $ferramenta)
### [{{ $ferramenta['nome'] }}]({{ $base }}/solucoes/{{ $slugFerramenta }})

{{ $ferramenta['resumo'] }}

@foreach ($ferramenta['opcoes'] as [$ancora, $rotulo, $titulo, $texto])
- [{{ $rotulo }}]({{ $base }}/solucoes/{{ $slugFerramenta }}#{{ $ancora }}): {{ $texto }}
@endforeach

Condições: {{ $ferramenta['nota'] }}

@endforeach
## Capacidades técnicas

- **Escrituração fiscal**: importação de EFD ICMS/IPI (blocos C, D, E, H) e EFD Contribuições
  (blocos A, M, F), notas, itens, apuração de ICMS e PIS/COFINS, retenções na fonte e inventário.
- **Importação de XML**: NF-e, NFS-e e CT-e, com acervo próprio e cruzamento contra o declarado no SPED.
- **Clearance de documentos fiscais**: conferência de documentos importados, conforme a modalidade disponível. A busca avulsa por chave tem disponibilidade própria; confira [Preços]({{ $base }}/precos) antes de considerar essa funcionalidade disponível.
- **Consulta e monitoramento de CNPJ**: situação cadastral, regime tributário, Simples Nacional,
  CND federal/estadual/municipal, CRF do FGTS, CNDT e SINTEGRA.
- **Score de risco fiscal** por CNPJ, derivado das consultas efetivamente executadas.
- **Monitoramento processual**: descoberta de processos por CPF/CNPJ, acompanhamento de
  movimentações, agenda de prazos com feed `.ics` assinável e cálculo de atualização de débito judicial.
- **Certidões e due diligence**: certidões judiciais, protestos, sanções e consulta de matrícula de
  imóvel, com controle de validade e re-emissão.
- **BI fiscal**: cruzamento apuração × notas, ranking de participantes, análise por CFOP, catálogo
  de itens e fechamento mensal.

## Busca, acompanhamento e vigilância de processos

- Busca processual: localiza processos por CPF, CNPJ, OAB ou número conforme a cobertura de cada origem.
- Monitoramento de movimentações: acompanha os processos selecionados, com histórico e atualizações conforme a cadência disponível.
- Vigilância de CPF/CNPJ: procura novidades na relação de processos de uma parte em comparação com a linha de base, por tribunal e grau; não equivale ao acompanhamento de cada processo.
- Não há promessa de cobertura de todos os tribunais, de todos os processos nem de detecção antes da citação.

## Recursos restritos e planejados

- Relatórios Essencial, Completo, Busca de Bens e Inquilino: implementados, restritos ao administrador; sem contratação geral.
- Relatório de compra de imóvel, pesquisa de jurisprudência com IA, sites e atendimento conectado: planejados/em desenvolvimento; não apresentar como recursos liberados.
- Leitura de matrícula por IA: implementada sobre PDF já arquivado, com cobrança própria e acesso restrito ao administrador.
- A leitura assistida presente em relatórios é distinta da ferramenta futura de jurisprudência com IA.
- Tarefas, revisão de entregas, conversas e chat interno da equipe já estão implementados e seguem permissões da conta.

## Para quem

Contadores e escritórios contábeis, departamentos fiscais, escritórios de advocacia e imobiliárias
no Brasil. O uso pressupõe CNPJ ou CPF do alvo da consulta, não é uma base de dados aberta para
navegação, e sim execução de consultas autorizadas sob demanda. Fontes privadas de crédito e cadastro são identificadas separadamente das fontes oficiais.

## Cobertura e interpretação

- Catálogo não equivale a disponibilidade: fonte, localidade, alvo e plano podem restringir a execução.
- O resultado retrata a resposta da origem no momento da consulta, não uma garantia de ausência de risco.
- Correspondências por nome exigem revisão humana. A plataforma apoia a análise profissional.
- A [consulta pública de CNPJ]({{ $base }}/consulta) pode ser usada sem login. Os recursos do escritório dependem de conta.

## Páginas principais

- [Sobre a plataforma]({{ $base }}/sobre): identificação institucional e funcionamento
- [Consulta de CNPJ grátis]({{ $base }}/consulta): ferramenta pública sem login
- [Catálogo de APIs]({{ $base }}/apis): origem, parâmetros e disponibilidade de integração por fonte
- [Consultas]({{ $base }}/solucoes/consultas): consultas de pessoas, empresas e certidões
@foreach ($verticais as $v)
- [{{ $v['nav'] }}]({{ $base }}/solucoes/{{ $v['slug'] }}): {{ $v['card_titulo'] }}
@endforeach
- [Preços]({{ $base }}/precos): planos, preço por consulta e como o saldo é debitado
- [Dúvidas]({{ $base }}/duvidas): perguntas frequentes sobre EFD, SPED, consultas e segurança
- [Central de Conteúdo Fiscal]({{ $base }}/conteudos): guias e análises técnicas
- [Conteúdos sobre EFD]({{ $base }}/conteudos/efd): trilha editorial de EFD para contadores
- [Criar conta grátis]({{ $base }}/cadastro)
- [Contato comercial]({{ $base }}/agendar)
- [Termos de uso]({{ $base }}/termos)
- [Política de privacidade]({{ $base }}/privacidade)

## Contato

- E-mail: {{ \App\Support\Marca::emailContato() }}
- Telefone: {{ config('support.comercial_telefone') }}
