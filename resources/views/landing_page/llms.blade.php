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
    $trialSaldo = number_format((float) config('trial.saldo_reais'), 0, ',', '.');
    $trialDias = (int) config('trial.validade_dias');
@endphp
# {{ $marca }}

> Plataforma brasileira (pt-BR) de inteligência fiscal, processual e patrimonial. Consulta fontes
> oficiais em nome do usuário — Receita Federal, PGFN, SEFAZ, prefeituras, Caixa, TST, tribunais e
> cartórios — e devolve o resultado consolidado, com validade acompanhada e cobrança por consulta.
> Site oficial: {{ $base }}

## Modelo comercial

- **Saldo pré-pago em reais**, sem mensalidade obrigatória: paga-se por consulta executada.
- Conta nova recebe **R$ {{ $trialSaldo }} de saldo grátis, válido por {{ $trialDias }} dias**, sem cartão. O saldo e os benefícios do Corporativo são liberados no cadastro; ao vencer, a conta volta ao Gratuito se não houver assinatura vigente.
- Consulta que a origem não conseguiu responder não é cobrada — o valor volta para o saldo.

## Três operações na mesma plataforma

@foreach ($verticais as $v)
### {{ $v['card_titulo'] }} — [{{ $base }}/solucoes/{{ $v['slug'] }}]({{ $base }}/solucoes/{{ $v['slug'] }})

{{ $v['card_resumo'] }}

Recursos: {{ implode(' · ', $v['card_itens']) }}

@endforeach
## Capacidades técnicas

- **Escrituração fiscal**: importação de EFD ICMS/IPI (blocos C, D, E, H) e EFD Contribuições
  (blocos A, M, F) — notas, itens, apuração de ICMS e PIS/COFINS, retenções na fonte e inventário.
- **Importação de XML**: NF-e, NFS-e e CT-e, com acervo próprio e cruzamento contra o declarado no SPED.
- **Clearance de documentos fiscais**: verificação de NF-e e CT-e por chave de acesso contra a base
  oficial, incluindo situação, eventos e cancelamento.
- **Consulta e monitoramento de CNPJ**: situação cadastral, regime tributário, Simples Nacional,
  CND federal/estadual/municipal, CRF do FGTS, CNDT e SINTEGRA.
- **Score de risco fiscal** por CNPJ, derivado das consultas efetivamente executadas.
- **Monitoramento processual**: descoberta de processos por CPF/CNPJ, acompanhamento de
  movimentações, agenda de prazos com feed `.ics` assinável e cálculo de atualização de débito judicial.
- **Certidões e due diligence**: certidões judiciais, protestos, sanções e consulta de matrícula de
  imóvel, com controle de validade e re-emissão.
- **BI fiscal**: cruzamento apuração × notas, ranking de participantes, análise por CFOP, catálogo
  de itens e fechamento mensal.

## Para quem

Contadores e escritórios contábeis, departamentos fiscais, escritórios de advocacia e imobiliárias
no Brasil. O uso pressupõe CNPJ ou CPF do alvo da consulta — não é uma base de dados aberta para
navegação, e sim execução de consulta sob demanda em fonte oficial.

## Páginas principais

- [Soluções]({{ $base }}/solucoes): as três operações e por onde começar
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
