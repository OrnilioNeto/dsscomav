# Changelog

Todas as mudanças relevantes deste projeto são registradas neste arquivo.

Formato baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/).
A versão exibida no rodapé do sistema vem de `config/version.php` — mantenha os
dois arquivos em sincronia a cada release (ver `docs/operacao/VERSIONAMENTO.md`).

## [2.0.84] - 2026-12-04

### Corrigido
- **Motoristas apareciam como "jornada excedida" com dados antigos** até o
  gestor clicar em "Sincronizar agora". A tela `/admin/frota` agora atualiza o
  status automaticamente ao abrir (limitado a uma execução a cada 5 minutos) e
  recarrega sozinha a cada 60 segundos.
- O status de frota também é atualizado automaticamente no primeiro acesso de
  um motorista (login, dashboard ou treinamento) quando o cron do servidor não
  está rodando. Controlado por `AUTOTRAC_AUTO_SYNC_ON_REQUEST` (padrão `true`).
- O sync só marca o motorista como **online** quando há sessão aberta confirmada
  no `driverlogs`; falha da API, outro motorista no veículo ou ausência de
  veículo não geram mais "online" com login antigo nem bloqueio falso de 12h.
- As horas da jornada passam a ser calculadas pela **jornada aberta atual**
  (`frota_jornadas.login_time`), não pelo `ultimo_login_em`, que podia ser de
  um dia anterior.
- Jornadas anteriores são fechadas quando o motorista fica offline ou inicia
  uma nova sessão; quando a API não devolve o logout, o histórico não inventa
  duração com `now()`.
- O gate confirma ao vivo antes de bloquear um estado local ambíguo (online com
  login antigo, sem jornada aberta ou offline recém-atualizado).
- Documentação de deploy agora inclui o cron `schedule:run`; novo parâmetro
  `AUTOTRAC_AUTO_SYNC_ON_REQUEST` documentado em `docs/modulos/FROTA.md`.
- Testes em `tests/Feature/Modules/Frota/FrotaSyncTest.php`.

## [2.0.83] - 2026-11-19

### Adicionado
- **Folgas/atestados/licenças passam a isentar treinamentos quando cobrem a
  semana completa** (segunda a domingo) da liberação do conteúdo:
  - afastamento parcial não altera a pendência;
  - a isenção vale para lançamentos diários (`folga_dias`) e para programações
    ativas (`folga_programacoes`) que cubram os 7 dias;
  - o conteúdo sai do dashboard, do player, das listas de pendentes/vencidos,
    dos lembretes de WhatsApp e das contagens de certificados;
  - lembretes já enfileirados são cancelados antes do envio;
  - o Relatório de Auditoria ganhou o contador **"Afastados semana"**, a coluna
    **"Afastamento semana"** no CSV detalhado e a situação **"afastado na semana"**;
  - a tela de treinamentos do usuário exibe o selo **"Afastado na semana"**.
- Data de corte configurável em `config/folgas.php`
  (`FOLGA_ISENCAO_TREINAMENTO_DESDE`, padrão `2026-11-19`) para não alterar o
  histórico anterior.
- Documentação em `docs/modulos/FOLGAS.md`.
- Testes em `tests/Feature/TrainingAbsenceExemptionTest.php`.

### Alterado
- `User::eligibleForContent()`/`isEligibleForContent()` agora consideram
  afastamentos de semana completa.
- A tela `/admin/prazos-treinamentos` passou a reutilizar a elegibilidade
  completa também para quem já iniciou o conteúdo (isenções manuais e
  afastamentos deixam de aparecer como pendentes).
- API de treinamentos (`/api/v1/trainings`) passa a ocultar/bloquear conteúdos
  isentos (férias ou afastamento de semana completa).

## [2.0.82] - 2026-11-13

### Adicionado
- **Módulo EPI — relatórios em PDF das abas de controle**: botão "Baixar PDF"
  nas abas Catálogo, Controle de Estoque (saldos e movimentações), Fardamento,
  Histórico de Entregas, Filiais, Devoluções e Filtros de Máscara.
  - Novas rotas `GET /epi/relatorio/{relatorio}/pdf` (permissão `epi`) geradas
    sob demanda com TCPDF, sem persistir arquivos.
  - Os relatórios respeitam os filtros da tela (catálogo, busca/situação/limiar
    do estoque, tipo/período/texto das movimentações e filial ativa).
  - Exportações registradas na auditoria (`module: epi`).
  - Lógica de fardamento extraída para `App\Services\EpiFardamentoService`
    (compartilhada entre a tela e o PDF), sem mudança de regra.

### Corrigido
- **Cabeçalhos invisíveis nos PDFs (TCPDF)**: o CSS usava o atalho `background`
  (não suportado pelo TCPDF) com texto branco, deixando os títulos das colunas
  brancos sobre fundo branco. Trocado por `background-color` nos relatórios de
  EPI, avaliações, auditoria, folgas e projeto pedagógico.
- **Colunas desalinhadas nos PDFs**: o corpo das tabelas ficava com colunas de
  largura igual enquanto o cabeçalho respeitava os percentuais. Novo
  `App\Support\PdfTableWidths` recalcula/normaliza as larguras e replica na
  primeira linha do corpo (EPI, avaliações e auditoria).

## [2.0.81] - 2026-11-08

### Adicionado
- **Módulo Frota e Jornada (acesso de motoristas aos treinamentos)**:
  - Integração com a **Autotrac ATIC API** (`/v1/drivers`, `/v1/driverstatus`,
    `/v1/driverlogs`) via cURL nativo, credenciais criptografadas e tela de
    configuração (`/admin/frota/configuracao`).
  - Motoristas (`motorista`/`motorista_monitor`) só acessam as rotas de
    treinamento (web e API) quando estão com jornada aberta no rastreador.
    Login, dashboard, perfil, EPI, social, ranking e certificados já emitidos
    continuam liberados.
  - Tolerância configurável de 30 min quando a Autotrac está indisponível e
    bloqueio de sessões acima de 12h (ambos configuráveis).
  - **Liberação manual** pela gestão, com motivo opcional, validade e
    auditoria (`/admin/frota/liberacoes-treinamento`, exportação CSV).
  - Comandos `frota:sync` (agendado a cada 5 min) e `frota:diagnostico`.
  - **Kill switch global** `AUTOTRAC_GATE_ENABLED`: a regra fica desligada
    enquanto `false` e ativa a verificação de jornada quando `true`.
  - Permissões novas: `frota` e `integracao_autotrac`.
  - Documentação em `docs/modulos/FROTA.md`.

### Alterado
- `routes/web.php` e `routes/api.php`: rotas de treinamento passam pelo
  middleware `driver.training`.
- Dashboard do usuário e respostas da API (`login`, `me`, `dashboard`) exibem
  o estado `acesso_treinamentos`.
- Tela `/admin/frota/configuracao`: o botão "Testar conexão" agora valida
  diretamente os campos preenchidos no formulário e auto-preenche o código
  da conta descoberto.
- Telas de gestão de frota (`/admin/frota`, `/admin/frota/historico`,
  `/admin/frota/liberacoes-treinamento`): exibição de CPF completo para
  gestores autorizados via helper `format_cpf()`.
- `docker/entrypoint.sh`: preservação das variáveis do `.env` ao reiniciar
  o container local sem sobrescrever alterações do desenvolvedor.
- `.gitignore`: pasta `/Documentacao/` (documentação externa) não é versionada.

## [2.0.80] - 2026-10-30

### Corrigido
- **Campos de fardamento no cadastro web de usuários**: restaurados os campos
  "Tamanho da Camisa", "Tamanho da Calça" e "Numeração da Bota" nas telas de
  criar (`/usuarios/create`) e editar (`/usuarios/edit`) usuário, dentro da
  seção "Dados de Fardamento". O bloco havia sido removido acidentalmente no
  commit `064a89a` ("criando api para o app"). O backend já estava intacto
  (colunas em `users`, `$fillable`, validação e whitelist no `UserController`),
  então os tamanhos voltam a ser gravados pelo painel e passam a alimentar a
  aba **Fardamento** do módulo de EPI.

## [2.0.79] - 2026-10-28

### Segurança e Integridade
- **Proteção Antiburle Avançada no Player de Vídeo**:
  - Isolamento de escopo JavaScript via IIFE `(function () { 'use strict'; ... })();`, removendo variáveis e rotinas de salvamento do escopo global `window` (bloqueando injeção e alteração via console DevTools / F12).
  - Bloqueio rígido de aceleração de reprodução: congelamento do protótipo `HTMLMediaElement.prototype.playbackRate` (`configurable: false`), travando a velocidade estritamente em `1.0x`.
  - Desativação de controles e atalhos de teclado nativos no player YouTube (`controls=0&disablekb=1&modestbranding=1&rel=0&iv_load_policy=3&fs=0`).
  - Barreira de segurança e validação de relógio físico no backend: validação de tempo decorrido de parede (`diffInSeconds(now, data_inicio)` e batimentos de sessão), rejeitando no servidor saltos irreais e bloqueando a liberação da avaliação se o usuário não tiver assistido a no mínimo 95% do tempo físico do vídeo.
  - Cálculo de porcentagem exclusivamente no servidor: o backend descarta o percentual enviado pelo cliente e o recalcula matematicamente através de `(tempo_assistido / duracao) * 100`.

### Corrigido
- **Precisão de Tempo Assistido e Segundos**:
  - Correção na apuração da duração total exata `(carga_horaria * 60) + carga_horaria_segundos` em todo o ciclo de vida do treinamento (player, relatórios Excel e emissão de certificados).
  - Eliminação de truncamento prematuro de segundos finais do vídeo ao concluir treinamentos.
  - Preservação da `data_inicio` original em caso de reprovação na avaliação (`avaliacao_reset`), mantendo a rastreabilidade integral da jornada do aluno.
  - Sincronização entre `user_progress` e `certificates`: ambos agora guardam o tempo integral idêntico, evitando discrepâncias entre relatórios analíticos e certificados impressos.

### Auditoria e Conformidade
- **Laudo Técnico Pericial NR-01 Anexo II**: elaborado documento oficial de auditoria em `docs/operacao/LAUDO_AUDITORIA_TEMPO_VIDEO.md` detalhando a causa raiz, a correção aplicada e a justificativa legal das regularizações retroativas de tempo assistido.
- **Comando de Reconciliação**: criado comando artisan `training:reconcile-watched-times` com registro de auditoria em `audit_logs` e `training_logs`.

## [2.0.78] - 2026-10-24

### Adicionado
- **Módulo Cronograma de Conteúdo**: nova página (`/admin/cronograma-conteudo`) para planejar e acompanhar os conteúdos (DSS/treinamentos) já liberados e os próximos, com cadastro/edição de nome, data prevista de liberação e observações.
- **Status automático** do cronograma: Listado (sem data), Previsão (com data, sem treinamento), Programado (vinculado a treinamento criado) e Realizado (ao chegar na data de liberação).
- **Vínculo com Treinamentos**: seletor de item do cronograma na tela de criar/editar treinamento, com preenchimento automático de título/data e auto-vínculo por correspondência de nome.
- **Flags de materiais prontos** (PPTX, PDF, Vídeo, YouTube) no cadastro/edição, com badges na listagem para identificar o que falta finalizar.

### Alterado
- Multi-tenancy: tabela `cronograma_conteudos` com `tenant_id` e escopo por tenant.

## [2.0.77] - 2026-10-16

### Adicionado
- **Filtros de máscara no módulo de EPI** (filtros de reposição de respiradores,
  que **não são EPIs**): nova aba "Filtros de Máscara" com mini-catálogo de tipos
  de filtro (nome, fabricante, nº CA e duração padrão em dias), lançamento do
  filtro vinculado à máscara (entrega ativa do colaborador), quantidade com
  padrão de **1 par (2 unidades)**, data de instalação e **data de vencimento**
  com sugestão automática pela duração do tipo.
- **Alertas de vencimento dos filtros** (vencidos e vencendo em 30 dias): bloco
  no painel de monitoramento com **botão para ocultar/exibir somente os alertas
  de filtros** (preferência salva no navegador), 2 KPIs ("Filtros vencidos" e
  "Filtros vencem em 30d"), badge na aba e coluna "Falta p/ troca" (dias
  restantes) na lista de filtros ativos.
- **Descarte do filtro** com motivo (vencido, danificado, substituição, perda,
  outro), data e observação, com histórico auditável. A máscara do colaborador
  **nunca é alterada**: sem devolução e sem movimentação de estoque. Inclui
  exclusão de lançamento para correção de erro.
- **Assinatura dos filtros na mesma regra das entregas de EPI**: o gestor apenas
  vincula o filtro (sem coleta no ato) e o vínculo já entra como **assinatura
  pendente**; o colaborador recebe a **notificação no sino do topo** (a
  contagem agora soma entregas e filtros pendentes) e assina em
  `/epi/assinaturas`, onde os itens recebidos ficam listados. Na Gestão de
  Assinaturas o gestor pode reenviar (volta a pendente) ou cancelar (descarta o
  filtro).
- Correção de **colaboradores duplicados** no módulo de EPI: a sincronização de
  usuários (`syncColaboradoresFromUsers`) agora ignora usuários sem CPF e
  normaliza/mescla CPFs formatados, e a listagem do módulo deduplica registros
  legados repetidos (mantendo o registro com entregas).
- Exibição dos filtros na **ficha individual** (impressão NR-06), na **ficha
  pública (QR Code)** e na API mobile (`GET /api/v1/epi/ficha/me`).
- Novas tabelas `ss_epi_filtro_tipo` e `ss_epi_filtro` (multi-tenant,
  auditáveis) e rotas de filtros sob o módulo `epi` (`permission:epi`).

### Notas de deploy
- Rodar `php artisan migrate --force` (novas tabelas `ss_epi_filtro_tipo` e
  `ss_epi_filtro`).

## [2.0.76] - 2026-10-16

### Adicionado
- **Relatório de Auditoria Gerencial reconstruído** (`/relatorios/auditoria`):
  base de cálculo com metodologia explícita (exclui **somente** super_admin e
  usuários marcados como teste), índice de conformidade por usuário × conteúdo,
  situação detalhada (concluído em dia/atraso, em andamento, não iniciado,
  prazo expirado), tratamento de **ausências justificadas** (férias, folgas,
  atestados, licenças, isenções de conteúdo e prazos estendidos), evolução
  mensal, resumo da trilha de auditoria (`audit_logs`, condicionado à permissão
  `auditoria`) e filtros avançados (período, perfil, status, setor, cargo,
  empresa, conteúdo, tipo de treinamento, obrigatórios e inclusão de afastados
  no denominador). Exportações **CSV detalhado**, **CSV de ausências** e
  **PDF executivo** com data/hora, autor, filtros aplicados e **SHA-256 do
  recorte** (mesmo digest no CSV e no PDF para os mesmos filtros), registradas
  na auditoria.
- **Relatório de Avaliações e Notas** (`/relatorios/avaliacoes`): notas por
  usuário × treinamento (última avaliação), resultado (aprovado/reprovado/
  pendente), tentativas, data/hora de início e conclusão, tempo assistido,
  certificado emitido com status de validade, desempenho por treinamento
  (média e taxa de aprovação) e **histórico de tentativas** (`training_logs`)
  como evidência de auditoria. Filtros por período, base da data, resultado,
  nota mínima/máxima, usuário, perfil, status, setor, cargo, empresa e tipo de
  conteúdo; exportações CSV (resultados e tentativas) e PDF.
- Novo escopo `User::auditEligible` (exclusão apenas de super_admin e teste) e
  `User::visibleToViewer` (escopo admin × super_admin) para relatórios.
- Índices de apoio em `user_progress.data_inicio`, `user_progress.data_conclusao`
  e `certificates.data_emissao`.

### Notas de deploy
- Rodar `php artisan migrate --force` (novos índices dos relatórios).
- Manter `php artisan schedule:run` ativo (sem mudança de comandos).

## [2.0.75] - 2026-10-15

### Adicionado
- **Prazo de conclusão dos treinamentos**: o usuário tem até as **23:00 do
  domingo subsequente à liberação** para assistir o vídeo e responder a
  avaliação. O prazo aparece no player e nos cards do dashboard ("Prazo até
  ..."; destaque nos últimos 2 dias).
- **Seção "Prazo Expirado" no dashboard do usuário**: treinamentos fora do
  prazo saem das seções ativas (inclusive "Meus Treinamentos") e ficam
  visíveis, porém bloqueados, com aviso para procurar o gestor.
- **Bloqueio após o prazo**: player, atualização de progresso, envio da
  avaliação e conclusão (web e API mobile) passam a exigir prazo vigente;
  usuários de teste e admins continuam com acesso livre.
- **Gestor de Prazos (`/admin/prazos-treinamentos`, módulo `prazos`)**:
  lista usuários com prazo expirado (ou vencendo em até 7 dias) — inclusive
  quem nunca iniciou — e permite liberar um **novo prazo** (data/hora
  customizável, sugestão: 23:00 do próximo domingo) com justificativa
  obrigatória, registrada em `training_logs` e na auditoria. O progresso do
  usuário é mantido e o treinamento volta para "Em Andamento".
- É possível **remover a prorrogação** (volta ao prazo padrão). Link no menu
  Administração; faseamento de prazo na API (`prazo_conclusao`,
  `prazo_estendido`, `prazo_expirado`).
- **Avaliação unificada (banco de questões) para DSS e Treinamento**: o bloco
  separado "Avaliação do DSS (pergunta única)" saiu do cadastro — agora os dois
  tipos usam somente "Avaliação (Banco de Questões)", com sorteio, quantidade
  de questões e nota mínima. DSS antigos com pergunta única são pré-carregados
  no banco ao abrir a edição e convertidos ao salvar (a prova segue funcionando
  com o formato antigo até a conversão). A avaliação continua obrigatória
  (mínimo de 1 questão no banco).

### Notas de deploy
- Rodar `php artisan migrate --force` (novos campos em `user_progress`).
- Gestores com perfil `admin` já acessam a página; para tenants SaaS, o
  módulo `prazos` precisa estar habilitado no painel da plataforma.

## [2.0.74] - 2026-10-15

### Adicionado
- **Recuperação de senha por e-mail (self-service)**: link "Esqueci minha
  senha" no login, páginas `/esqueci-senha` e `/redefinir-senha/{token}`, e
  e-mail em pt-BR com link válido por 60 minutos (`RedefinirSenhaNotification`
  + `PasswordResetController`).
- Resposta sempre genérica para não revelar se o e-mail está cadastrado
  (anti-enumeração) e auditoria de solicitações, falhas e conclusões
  (`password_reset_*`, módulo `auth`).
- Throttle dedicado: `password-email` (3/min por e-mail+IP e 10/min por IP)
  e `password-reset` (10/min por IP).

### Alterado
- Após redefinir a senha, o `remember_token` é rotacionado, o token de
  recuperação é apagado e o usuário volta ao login (sem autenticação
  automática).

### Notas de deploy
- Configure `MAIL_*` no `.env` (ver `docs/operacao/INSTALACAO.md`) — sem SMTP
  os e-mails de recuperação não são entregues. SMTP: `mail.previaseg.com`,
  porta `465` (SSL), usuário `suporte@previaseg.com`.
- Remetente padrão dos e-mails: `suporte@previaseg.com` (fallback em
  `config/mail.php`), sobrescrevível por `MAIL_FROM_ADDRESS` ou pelo campo
  **E-mail remetente** do tenant (white-label).

## [2.0.73] - 2026-10-12

### Corrigido
- Salvar o cadastro do EPI agora **sincroniza** o vencimento das entregas
  ativas com a vida útil atual (data da entrega + vida útil), mesmo sem alterar
  o valor — corrige entregas antigas calculadas pela regra anterior. Entregas
  devolvidas/inativadas — inclusive itens descartados — são preservadas. A
  mesma regra vale para o cadastro em massa via CSV.
- Novo comando `php artisan epi:recalcular-vencimentos` para corrigir em massa
  todas as entregas ativas (data da entrega + vida útil atual), iterando por
  tenant quando o multi-tenancy está ativo.

### Alterado
- O vencimento das entregas passa a ser sempre a data da entrega somada à vida
  útil do catálogo; a validade do lote informada na entrada de estoque deixa de
  ter prioridade e fica apenas como registro de referência.

## [2.0.72] - 2026-10-04

### Adicionado
- Validação do número no WhatsApp antes de enfileirar (gateway
  `POST /api/chat/{sessionId}/check`): grava o **JID canônico** retornado, o que
  corrige os casos em que o número só entrega no formato antigo (sem o nono
  dígito). Números que não existem no WhatsApp viram `pulado` com o motivo,
  em vez de mensagem que fica presa em "enviado".
- Webhook de status de entrega `message.status` do WA-AKG → DSS
  (`POST /api/lembretes-whatsapp/status`, assinatura HMAC via `WA_WEBHOOK_SECRET`)
  com as colunas `delivery_status`/`delivered_at` e coluna **Entrega** no
  histórico (`enviado` ≠ `entregue`).
- Diagnóstico mostra se o segredo do webhook está configurado.

## [2.0.71] - 2026-10-04

### Adicionado
- Comando `php artisan lembretes:diagnostico`: mostra a configuração da
  integração (flag, URL, sessão, API key mascarada, janela, cache de config),
  o status real da sessão no WA-AKG e as contagens da fila por tenant.
- Badge ao vivo do status da sessão (reutilizável) na tela de **Disparo**; o
  botão **Enviar agora** fica desabilitado com explicação no tooltip quando a
  integração está desativada ou a sessão desconectada.
- Dicas de rede Docker (`host.docker.internal`) e porta do WA-AKG (`PORT`) na
  documentação do módulo.

## [2.0.70] - 2026-10-04

### Adicionado
- Botão **Enviar agora** na tela de disparo dos Lembretes WhatsApp: envia a
  seleção imediatamente (`lembretes:processar --force` na mesma requisição,
  ignorando agendamento e janela), útil para testes locais e urgências. Exige
  integração ativa e sessão conectada (senão nada é enfileirado) e mantém o
  teto diário; o flash informa enviados/falhas/na fila.

## [2.0.69] - 2026-10-04

### Adicionado
- Tela **Disparo** no módulo Lembretes WhatsApp
  (`/admin/lembretes-whatsapp/disparo`): panorama de **todos os treinamentos**
  com elegíveis, concluídos e pendentes (contagens em cache por 10 min, com
  atualização manual) e lista completa dos pendentes do treinamento escolhido,
  com filtros (tipo de usuário, nome/CPF), seleção em massa e envio em lote.
- Navegação por abas **Disparo | Histórico** no módulo.

### Alterado
- Atalhos "Lembrar pendentes" (Foco no Treinamento) e "Lembrar" (Desempenho por
  Conteúdo) do relatório agora abrem a tela de disparo já com o treinamento
  selecionado (modal removido).
- Disparo em lote passa a recusar treinamentos inativos ou ainda não liberados e
  usa formulário padrão com redirect + mensagem de sucesso (mantém resposta JSON
  para chamadas assíncronas).

## [2.0.68] - 2026-10-04

### Alterado
- Processador de lembretes WhatsApp (`lembretes:processar`) passa a rodar a cada
  **5 minutos** e somente na janela configurada (padrão 08:00–18:00), reduzindo de
  1.440 para ~120 execuções/dia.
- O comando verifica a fila antes de qualquer consulta pesada: com a fila vazia,
  encerra sem contar teto/falhas e **sem consultar a sessão no gateway**.
- Intervalo padrão entre lembretes ajustado para 300–600s (`WA_DELAY_MIN`/
  `WA_DELAY_MAX`), coerente com a nova cadência do processador (textos do modal,
  histórico e documentação atualizados).

## [2.0.67] - 2026-10-04

### Adicionado
- Módulo **Lembretes WhatsApp** (`lembretes_whatsapp`, `app/Modules/LembretesWhatsapp`):
  botão "Lembrar pendentes" no relatório de treinamentos que lista os colaboradores
  que não concluíram o conteúdo, permite selecionar quem recebe, editar a mensagem
  (placeholders `{nome}` e `{treinamento}`) e enfileira envios personalizados.
- Integração com o gateway **WA-AKG** (Baileys) por envio unitário
  (`POST /api/messages/{sessionId}/{jid}/send`), com cURL nativo e configuração
  em `config/whatsapp.php` (`.env`: `WA_GATEWAY_URL`, `WA_GATEWAY_API_KEY`,
  `WA_GATEWAY_SESSION` etc.).
- Comando `lembretes:processar` (agendado a cada minuto) que envia um a um, com
  intervalo aleatório de 45–180s, janela 08:00–18:00 em dias úteis, teto diário,
  checagem da sessão e pausa automática após falhas consecutivas.
- Histórico em `/admin/lembretes-whatsapp` (filtros, KPI, cancelamento de itens
  na fila, indicador da sessão do gateway) e tabela `training_reminders`.
- Helper `phone_to_jid()` (normalização de telefone brasileiro para JID) e aviso
  no modal de quem já recebeu lembrete no dia (reenvio fica a critério do gestor).
- Documentação em `docs/modulos/LEMBRETES_WHATSAPP.md` (inclui boas práticas
  anti-ban e operação do gateway).

## [2.0.66] - 2026-10-03

### Adicionado
- Data de **liberação** do conteúdo (segunda-feira agendada) exibida nas listas e
  cards: dashboard do usuário, lista de treinamentos, detalhe, campos
  "Treinamento" dos relatórios (treinamentos, certificados, auditoria e IA),
  isenções de férias e reassistir. Quando não há data de liberação, usa a
  publicação e, por último, a criação do registro.
- Regra única de elegibilidade em `User::eligibleForContent()`: cadastro após a
  semana de liberação, público-alvo/atribuição, isenção de férias do conteúdo e
  férias na data de liberação.

### Alterado
- Listas de conteúdo passam a ser ordenadas pela data de liberação (liberados
  mais recentes primeiro; bloqueados com a próxima liberação primeiro) em vez da
  data de cadastro.
- Relatórios de conteúdo (tela de treinamentos, PDFs, CSV, auditoria e relatórios
  com IA) não contabilizam mais usuários inelegíveis, isentos por férias ou em
  férias na data de liberação — em totais, taxas, listas de pendentes/concluídos/
  não iniciados e resumo por conteúdo.
- Taxa de conclusão (`Training::getTaxaConclusao`) passa a usar a base elegível
  do conteúdo.

### Corrigido
- Usuários sem liberação para o conteúdo ou em férias apareciam como "não
  iniciados" e inflavam as taxas em relatórios e dashboards.

## [2.0.65] - 2026-10-02

### Adicionado
- Botão **Remover fundo** do certificado, disponível no painel da Plataforma
  (`/plataforma/configuracoes`, fundo padrão) e no cadastro de cada cliente
  (`/plataforma/{cliente}`). Ao remover, o arquivo é apagado e o certificado
  volta a usar o fundo padrão (cliente → fundo padrão da plataforma → imagem
  padrão do sistema).

## [2.0.64] - 2026-10-02

### Corrigido
- Erro 500 ao baixar certificado novo com selo **REASSISTIDO**: a chamada
  `RoundedRect` do TCPDF recebia o estilo no argumento errado. Corrigido e
  coberto por teste.
- Geração do certificado com rede de segurança: se o modelo novo falhar,
  registra no log e entrega o layout legado (não retorna mais 500).

### Adicionado
- Página **/plataforma/configuracoes** — fundo padrão do certificado da empresa
  raiz (sem tenant), com upload pelo super admin (nova tabela
  `platform_settings`).
- Resolução do fundo: tenant → fundo padrão da plataforma → imagem padrão do
  sistema → moldura.

### Alterado
- QR Code só é desenhado se o retorno for um PNG válido; recorte do logo agora
  usa `storage/app/certificado` (evita restrição de open_basedir) e converte
  WebP para PNG quando possível.

## [2.0.63] - 2026-10-02

### Adicionado
- Certificado único e profissional (A4 paisagem) para todos os **novos**
  certificados: fundo azul/dourado, título, narrativa, dados completos
  (beneficiário, treinamento, carga horária, início/fim, tempo assistido,
  instrutor), QR Code e assinaturas.
- Campo **Fundo do certificado** no painel da Plataforma (`/plataforma` →
  cliente) para o super admin enviar a imagem de base; sem upload, usa a
  imagem padrão `public/images/certificado-fundo.png`.
- Coluna `certificates.template_version` (2 = modelo novo) e
  `tenants.fundo_certificado`.

### Observação
- Certificados já emitidos (`template_version` nulo) continuam sendo gerados
  exatamente como antes — nada muda para eles.
- Novos certificados usam o modelo único para todos os tipos (DSS e Treinamento).

## [2.0.62] - 2026-10-02

### Adicionado
- Carga horária do treinamento agora usa um **campo único no formato MM:SS**
  (ex.: 20:30) no cadastro e na edição, aceitando também apenas minutos.
  Nova coluna `trainings.carga_horaria_segundos` (nula para registros antigos).
- Player, API e cálculos de progresso passam a usar a duração total em segundos
  para treinamentos novos; exibição da carga horária atualizada em listas,
  certificados e relatórios.

### Observação
- Nenhum registro existente é alterado: quando `carga_horaria_segundos` é nulo,
  o comportamento permanece exatamente o anterior (`carga_horaria * 60`).

## [2.0.61] - 2026-10-02

### Corrigido
- Instabilidade do modal de avaliação (abria e fechava sozinho): o modal foi
  substituído por um painel fixo abaixo do vídeo.
- Avaliação agora tem bloqueio validado no servidor: o envio das respostas é
  recusado antes de 99% de conclusão do vídeo, mesmo que o painel seja
  reabilitado via DevTools/F12.
- Bloqueio global de teclado do player não interfere mais na digitação da senha
  de re-identificação nem na seleção das alternativas.

### Alterado
- Avaliação do treinamento agora aparece abaixo do vídeo: perguntas e opções
  ficam visíveis, porém desabilitadas, e são liberadas automaticamente após
  100% de conclusão do vídeo (com aviso ao usuário).
- Re-identificação por senha (NR-01 Anexo II) validada no envio das respostas
  para treinamentos do tipo **Treinamento**; DSS segue dispensando a senha.

### Removido
- Rota `POST /treinamentos/{id}/avaliacao/iniciar` e o modal de avaliação.

## [2.0.60] - 2026-09-25

### Adicionado
- Gestão de EPI / Devoluções: botões **Alterar** e **Excluir** no histórico de
  devoluções. Alterar reabre o lançamento para correção (quantidade, motivo,
  destino e observação); Excluir remove o registro e reverte estoque e status
  da entrega ao estado anterior ao lançamento.
- Migration `ss_e_nb_devolucao_id` em `ss_epi_estoque` — vincula cada movimento
  de devolução ao lançamento correspondente (com backfill dos registros antigos).

### Alterado
- Confirmação por senha antes da avaliação agora é exigida apenas para
  treinamentos do tipo **Treinamento**; DSS inicia a avaliação direto.

## [2.0.58] - 2026-09-17

## [2.0.57] - 2026-09-17

### Alterado
-modificado o modulo de folgas agora contem, lancar periodo de folga, remover folgas, programar folga

## [2.0.56] - 2026-09-18

### Corrigido
- `tenant:backfill` agora identifica o tenant raiz pelo **slug** (nunca por
  `Tenant::first()`), evitando atribuir os dados do cliente atual a outro cliente
  já cadastrado (causa do vazamento entre tenants na ativação).
- Diagnóstico de isolamento: alerta quando a flag multi-tenant está desligada com
  vários clientes cadastrados.

### Adicionado
- Comando `php artisan saas:doctor` — diagnóstico somente leitura (flag efetiva,
  tenants, dados por tenant e riscos de isolamento).
- Opção `--dry-run` no `tenant:backfill` (simula sem gravar).
- Runbook `docs/operacao/ATIVAR_MULTITENANT.md`.

## [2.0.55] - 2026-09-18

### Removido
- app/Modules/Exemplo/ (provider, controller, model, rota, view, migration e README — 7 arquivos)
- Os 2 testes que dependiam dele (test_modulo_de_exemplo... e test_rota_do_modulo...); no lugar, entrou um teste pequeno do provider base (slug)

### Adicionado
- app/Modules/.gitkeep — mantém a pasta app/Modules versionada (vazia, pronta para o Agendamento)
- database/migrations/2026_09_17_000400_drop_exemplo_registros_table.php — remove a tabela exemplo_registros se ela existir (no servidor, foi criada quando você rodou o migrate; em banco novo é no-op)

## [2.0.54] - 2026-09-18

### Alterado
- CHANGELOG.md e version.php com a versao correta em sincronia com o git hub

## [2.1.0] - 2026-09-17

### Adicionado
- Infraestrutura de módulos autocontidos em `app/Modules/<Nome>` (sem dependência
  externa): descoberta automática via `ModulesServiceProvider`, rotas/views/migrations/
  commands próprios (`App\Support\Modules\ModuleServiceProvider`).
- Registro de menu automático por módulo (`ModuleRegistry` + `registerMenu()`),
  filtrado por permissão do usuário — sem editar o layout a cada módulo.
- Guia `docs/modulos/GUIA_MODULOS.md` (como criar um módulo em 10 passos).
- Testes da infraestrutura modular (`tests/Feature/Modules`).

### Alterado
- Matriz de permissões agora lê os módulos de `config/modules.php` (fonte única;
  antes havia duplicação de labels no `PermissionController`).

## [2.0.0] - 2026-09-16

### Segurança
- Uploads com nome/extensão gerados no servidor (allowlist de MIME) em treinamentos,
  materiais (inclusive upload em chunks), splash, EPI, perfil e rede social.
- Bloqueio de execução de scripts em `public/storage` e `public/uploads` via `.htaccess`.
- Correção de escalação de privilégio: `role_id = super_admin` e campos sensíveis
  não são mais aceitos por `$request->all()` em usuários (web e API).
- Proteções contra exclusão/edição de super_admin por admins comuns e auto-exclusão.
- Rate limit no login web (`throttle:login`, 5/min por CPF+IP e 20/min por IP).
- Senha não fica mais no flash de sessão em falhas de login.
- Mascaramento de PII (CPF, e-mail, telefone) em validação pública de certificado
  e na ficha pública da API (LGPD).

### Adicionado
- Sistema de auditoria (`audit_logs`) com trilha de login/logout/falhas, CRUD de
  usuários, treinamentos, certificados, permissões, tenants, EPI, folgas e
  materiais, com mascaramento de dados sensíveis.
- Tela `/admin/auditoria` com filtros (usuário, evento, módulo, período, busca),
  exportação CSV e permissão dedicada (`auditoria`).
- Comando `audit:prune` (retenção configurável em `AUDIT_RETENTION_DAYS`) agendado
  diariamente.
- Controle de versão exibido no rodapé: `v2.0.0 — atualizado em 16/09/2026`.

### Corrigido
- Middleware de logs agora registra usuário/tenant após a resolução da sessão,
  usa IP correto atrás de proxy e mascara tokens em URLs.
- Exceções não são mais registradas em duplicidade no canal `system`.
- Rodapé do layout sem tag de abertura `<footer>` (HTML inválido).

## [1.0.0]

- Versão inicial da Platarforma DSS.
