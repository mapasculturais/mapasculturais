# Changelog

Todas as mudanças notáveis no projeto serão documentadas neste arquivo.

O formato é baseado no [Keep a Changelog](https://keepachangelog.com/pt-BR/1.0.0/)
e este projeto adere ao [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [UNRELEASED]

### Correções
- **Layout da seção de redes sociais**: na edição de agente, o conteúdo da seção de redes sociais vazava para fora do card, a descrição e os rótulos dos campos ficavam excessivamente afastados e o ícone de expandir/recolher ficava longe da borda direita (o desalinhamento do ícone também ocorria na visualização pública da ficha). Agora o bloco recolhível ocupa toda a largura do card, a descrição acompanha o cabeçalho no mesmo padrão das demais seções e os rótulos mantêm o espaçamento padrão dos campos.

### Melhorias
- Melhora a navegação entre etapas na configuração do formulário de inscrição no celular. Deslizar sobre o nome de uma etapa rola a lista, e arrastar pelo ícone ao lado do nome muda a ordem. O botão "Adicionar etapa" fica em uma linha própria.

## [7.9.4] - 2026-12-29

### Correções
- **Segurança: inscrições e conversas protegidas**: uma falha permitia que pessoas sem autorização, mesmo sem entrar no sistema, vissem inscrições e mensagens de chat que deveriam ser privadas. Agora só vê essas informações quem tem permissão. Afeta as versões 5.0.25 a 5.0.32 e 5.1.55 a 7.9.3. Recomendamos atualizar o quanto antes. Falha reportada por Cosme (Cosmess).
- **Segurança: dados pessoais protegidos na busca de inscrições**: pela busca, era possível descobrir se um e-mail, nome completo, CPF ou CNPJ pertencia a uma pessoa inscrita, mesmo sem ter acesso a esses dados. Agora a busca por dados pessoais só funciona para quem já pode vê-los, como a própria pessoa inscrita e a gestão do edital. A busca por número da inscrição e por nome público continua igual para todos.
- **Segurança: avaliações protegidas**: cada pessoa avaliadora recebe apenas as próprias avaliações nas consultas ao sistema. Quem administra a oportunidade continua com acesso a todas.
- **Segurança: lista de avaliações**: os filtros da lista passam a recusar valores inválidos, que poderiam ser usados para acessar informações indevidas.
- **Segurança: notificações e chaves de aplicativos**: cada pessoa só tem acesso às próprias notificações e às chaves dos próprios aplicativos.
- **Segurança: fases subsequentes protegidas na avaliação e no acompanhamento da inscrição**: ao abrir a avaliação ou o acompanhamento de uma fase, a página enviava no navegador dados de fases posteriores às quais a pessoa avaliadora não tinha acesso — incluindo status não publicado, campos preenchidos e nomes de arquivos anexados. Agora cada pessoa recebe apenas as fases que tem permissão para ver, e o status real da inscrição deixa de ser exposto antes da publicação para quem não gerencia o edital. Falha reportada por Leo Trujillo.
- **Segurança: comissão, pareceres e impressão da inscrição protegidos por permissão**: na tela de acompanhamento da inscrição, a lista de avaliadores e os pareceres de todas as fases deixam de ser enviados para quem não administra o edital, e os dados das fases da oportunidade deixam de expor a composição das comissões de avaliação para quem não tem controle. A rota de impressão da inscrição passa a exigir permissão de visualização e a incluir apenas as fases autorizadas.

### Melhorias não funcionais
- Novos testes automáticos conferem que informações privadas não aparecem para quem não tem permissão e que cada perfil continua fazendo o que já podia fazer.
- Novos testes de privacidade em `RegistrationPhasesPrivacyTest` (e atualização de `RegistrationPartiallyApprovedStatusTest`) cobrindo o isolamento entre fases nas telas de avaliação, acompanhamento, impressão e serialização da inscrição, antes e depois da publicação.

## [7.9.3] - 2026-12-23
### Correções
- **Nota e resultado no acompanhamento da inscrição**: a tela mostrava "Pontuação: NaN" porque lia um campo que não vem no JSON da inscrição. Agora lê o resultado consolidado enviado pelo servidor, inclusive no detalhamento da avaliação técnica (totais que ficavam vazios) e na habilitação, que mostra "Habilitada"/"Inabilitada". Com `APPEAL_TWO_STAGE_PUBLISH` desligada, aparece só a pontuação: "Válido/Inválido" e "Habilitada/Inabilitada" repetiam o status da fase.
- **Recurso sem publicação em dois estágios**: com `APPEAL_TWO_STAGE_PUBLISH` desligada, o botão "Solicitar recurso" não aparecia e o servidor recusava o pedido por falta de resultado preliminar. Agora, com a variável desligada, recurso, acompanhamento e publicação voltam ao fluxo de estágio único da 7.8.
- **Correção de notas por recurso desligada**: com `APPEAL_SCORE_CORRECTION` desligada, os botões de designar e autoaplicar e as colunas de nota original e corrigida continuavam visíveis. Agora somem das listas e das planilhas, sem apagar correções já aplicadas. As duas variáveis do recurso só ligam com `true`, `1`, `on` ou `yes`; antes, `off` e `no` também ligavam.
- **Textos fixos sem tradução**: o aviso de tamanho máximo de upload do perfil do agente (edição de arquivos e de imagens) trazia o valor dentro da cadena traduzível e nunca era traduzido; agora usa `sprintf`. Passam a ser traduzíveis o link "Acesse aqui o seu painel" das notificações de solicitação, o título "Bônus por pontuação atribuídos" da planilha de avaliação técnica, a mensagem de validação "Você deve marcar ao menos uma opção.", a resposta "Edição realizada", os rótulos "Não utilizar"/"Obrigatório"/"Opcional" da relação com espaços e os textos do status da inscrição ("Solicitação de recurso criada com sucesso" e "Não enviada").
- **Anexos na exportação em PDF da inscrição**. O botão **Exportar PDF** reúne os anexos em PDF das fases de coleta que o usuário tem permissão para visualizar. A exportação passa a incluir PDFs com referências internas comprimidas. Se algum arquivo estiver indisponível ou não puder ser lido, a exportação informa a falha e indica a opção **Baixar Anexos (ZIP)** para consultar os arquivos disponíveis.
- **Hora final das ocorrências de evento**: ao criar uma ocorrência pela interface (BaseV2), a hora final informada era descartada e gravada igual à hora inicial. O formulário passa a enviar a duração em minutos, a partir da qual o servidor calcula a hora final, inclusive quando a ocorrência termina no dia seguinte. As ocorrências criadas antes da correção não são alteradas (#3700).

### Melhorias não funcionais
- Testes de regressão em `AppealTwoStageFlagOffTest`, `AppealTwoStagePublishTest` e `AppealScoreColumnsTest` para a nota no acompanhamento da inscrição e para `APPEAL_TWO_STAGE_PUBLISH` e `APPEAL_SCORE_CORRECTION` ligadas e desligadas: telas do proponente e da gestão, pedido de recurso, botões de designação, listas, planilhas e recusa no servidor.

## [7.9.2] - 2026-12-18

### Melhorias
- **Configuração de fases: datas no topo e recurso por checkbox**: reorganiza a aba Configuração de fases (BaseV2) sem mudar regras: ao abrir uma fase, o primeiro conteúdo é o bloco **"Datas da fase"**, aberto por padrão e recolhível, com as datas da fase, a **data de publicação dos resultados** na mesma linha (com "Publicar automaticamente") e, quando o recurso está ativo, as **datas do recurso**; a criação do recurso, que era por botão no corpo da fase, passa a ser por **checkbox** nesse bloco, nas fases de avaliação e de publicação final — marcar cria, desmarcar pede confirmação e exclui; em fluxo contínuo a criação fica oculta nas duas fases (a publicação final deixava de oferecer uma criação que o servidor recusava); o corpo do recurso (formulário, comissões, opções, status e publicação) continua abaixo, sem datas duplicadas.
- **Seções recolhíveis na configuração de fases**: todas as seções internas de uma fase aberta ganham **Expandir/Diminuir** e passam a nascer recolhidas — comissões, configuração do método de avaliação, avaliação automática por selos, campos visíveis aos avaliadores, status, publicação de resultados, autoaplicação, limites, categorias, tipos de proponente e faixas —, com títulos no tamanho padronizado; a **etapa de recurso**, quando ativa, também é uma seção recolhível com os blocos "Recurso" e "Resposta do recurso" dentro, que passam a exibir Expandir/Diminuir.

### Correções
- **Segurança: plano de trabalho protegido por permissão**: as rotas `/workplan` (ler, salvar e apagar meta ou entrega) só exigiam login, então qualquer usuário logado lia ou alterava o plano de trabalho de qualquer inscrição. Agora ler exige poder ver a inscrição (dono, gestor, suporte, avaliador atribuído ou quem preenche o monitoramento) e alterar exige poder modificá-la (dono só em rascunho, gestor, suporte ou quem preenche o monitoramento). O salvamento também recusa meta ou entrega que pertença a outra inscrição. A rota `/delivery` segue a mesma regra: entregas com status diferente de "Programada" deixam de ser públicas e o dono não altera nem apaga entregas depois do envio. Afeta as versões 7.6.0 a 7.9.1. Falha reportada por Leandro Gabriel (Cumbuc4).
- **Exclusão de critérios na fase em edição**: em editais com mais de uma fase de avaliação (por exemplo documental e técnica), a gestão bloqueava os botões de excluir critério ou seção na fase técnica ou de habilitação quando **outra** fase já tinha avaliações, mesmo sem nenhuma avaliação na fase aberta. A interface passa a usar o estado da fase que está sendo configurada (`hasStartedEvaluations` da entidade da fase), alinhado ao que o servidor já validava ao salvar.
- **Menu das fichas de agente, espaço, evento e projeto**: em alguns ambientes publicados, as abas de topo (Perfil, Portfólio, Público e similares) apareciam coladas na margem esquerda da tela, em vez de alinhadas ao conteúdo abaixo. Agora o layout fica igual ao esperado, com o menu na mesma coluna do texto da ficha.
- **Datas do recurso em fluxo contínuo com data final**: os campos "Data de término" do recurso e da resposta aparecem no bloco de datas do recurso quando o edital é de fluxo contínuo com a data final habilitada, pela mesma regra da fase principal. Antes ficavam ocultos nesse caso, enquanto o resumo "Data final" da etapa de recurso afirmava que havia data final.

### Melhorias não funcionais
- Teste de regressão em `EvaluationCriteriaDeletionTest` para o gestor excluir critério na fase técnica quando só a fase documental tem avaliações.
- Testes de autorização em `OpportunityWorkplanAuthorizationTest` para as rotas `/workplan` e `/delivery`.

## [7.9.1] - 2026-12-16

### Novas Funcionalidades
- **Lista de inscrições na mesma ordem da classificação final**: quando o edital usa cotas na avaliação técnica, as listas das fases seguintes (incluindo o recurso e a publicação final), a aba pública de Resultados e a planilha exportada passam a seguir a **mesma ordem da classificação da fase técnica**. Antes, essas listas ordenavam apenas pela nota, e a ordem podia ficar diferente: quem entrou por cota com nota menor aparecia mais abaixo, mesmo estando classificado dentro das vagas.
- **Explicação da posição de cada inscrição**: quem gerencia ou avalia a fase pode mostrar na lista colunas que explicam por que cada inscrição está naquela posição: se concorre por cota, por qual cota entrou, se ficou dentro das vagas, se ficou abaixo da nota de corte e, quando perdeu a vaga, qual inscrição ficou no lugar dela. Essas informações são sensíveis e **não aparecem para o público**, que vê apenas a lista já na ordem certa.
- **A classificação se atualiza sozinha**: quando algo que muda a ordem acontece (uma avaliação é enviada ou alterada, um dado de cota é corrigido, as vagas ou as regras do edital mudam, uma inscrição entra ou sai da lista), o sistema refaz a classificação em segundo plano, em alguns instantes. Várias mudanças seguidas viram um único cálculo. Na lista, o gestor vê quando a classificação foi atualizada pela última vez e pode clicar em **"Recalcular agora"** para forçar a atualização. Para isso, o serviço de tarefas em segundo plano da plataforma precisa estar funcionando; se estiver parado, use o botão. Nos editais que já existem, a primeira classificação é calculada na atualização do sistema.
- **Notas fixas na avaliação técnica**: o gestor pode definir as notas permitidas por critério, como `0,5,10`. No modo fixo, a pessoa avaliadora seleciona uma nota da lista e o sistema rejeita valores fora das opções, inclusive em rascunhos. O modo de pontuação e as opções ficam bloqueados após o início das avaliações.

### Correções
- **Oportunidade apenas para divulgação**: no modal de criação de oportunidade, o checkbox deixa de ser exibido como obrigatório. O campo permanece opcional, desmarcado por padrão, e a oportunidade pode ser criada sem marcá-lo.
- **Colunas de correção nas listas**: nota original, nota corrigida e diferença só aparecem nas listas de avaliações e de inscritos quando a fase já tem designação de correção. Sem designação, essas colunas ficam ocultas.
- **Limite de inscrições por agente**: quem administra vários perfis agora consegue inscrever cada perfil, mesmo depois de já ter inscrito outro. Antes, a primeira inscrição bloqueava os demais perfis. Se o perfil escolhido já atingiu o limite, aparece um aviso e o botão de inscrição fica desativado.
- **Média corrigida antes do envio**: na lista de inscritos, a média corrigida e a diferença ficam vazias enquanto a inscrição não tiver correção enviada. Antes, a média corrigida repetia a média original e a diferença aparecia como 0.
- **Planilha de correção**: a exportação de inscritos e de avaliações segue as mesmas regras da tabela. As colunas de nota original, nota corrigida e diferença só saem quando a fase já tem designação. A média corrigida e a diferença ficam vazias até a correção ser enviada. A diferença 0 passa a aparecer na planilha. A planilha técnica por avaliação inclui nota original, nota corrigida e diferença.
- **Modal de designação de corretores**: o grid deixa de quebrar e o número sequencial do avaliador (#N) passa a aparecer no slot, no seletor de corretor e no corretor designado.
- **Substituição do corretor designado**: ao trocar o corretor, o escopo ou a visibilidade, o botão Salvar designações fica disponível e grava a substituição. Antes, o botão ficava bloqueado porque a linha já designada não podia ser marcada.
- **Escopo liberado na designação**: quando a designação libera só alguns critérios, o corretor designado corrige apenas esses critérios. Quando libera só alguns campos, a correção mostra apenas os campos liberados, e os dados não liberados deixam de aparecer para o corretor na ficha da inscrição. A alteração direta da avaliação pelo corretor designado passa a ser recusada, para a correção seguir o escopo da designação.
- **Salvamento da correção com escopo parcial**: alterar a nota de um critério liberado falhava com a mensagem "Critérios fora do escopo liberado: status". A correção técnica passa a salvar a nota dos critérios liberados.
- **Desempate por critérios**: o desempate deixa de gerar um aviso interno quando alguma inscrição não tem o campo do critério preenchido. Em alguns ambientes, esse aviso impedia a lista de carregar.

### Melhorias não funcionais
- Testes de regressão para colunas e planilhas de correção, visibilidade das colunas sem designação, `publicityOnly` opcional, limite de inscrições por agente, escopo do corretor designado (bloqueio de PATCH direto e filtro da ficha), modal de designação e salvamento técnico com escopo parcial.
- Novos testes automáticos para a classificação com cotas: a ordem nas fases seguintes, a atualização sozinha e o que cada perfil pode ver. Os testes também passaram a apagar os arquivos que criam, o que evitava falhas aleatórias.

## [7.9.0] - 2026-12-09

### Novas Funcionalidades
#### Resultado preliminar e correção de avaliações pós-recurso
- **Resultado preliminar nas fases de avaliação**: o proponente terá acesso, na tela de acompanhamento da inscrição, ao resultado preliminar (pré-recurso) e o resultado final (pós-recurso) de cada fase de avaliação. A solicitação de recurso passa a depender da publicação do resultado preliminar, e não mais do status da inscrição. *e a gestão trabalha com snapshot do preliminar por inscrição*  
- **Correção do resultado da inscrição após recurso deferido**: o gestor designa um ou mais corretores (pessoa designada para corrigir o resultado da avaliação) por inscrição com prazo, possibilidade de reabertura de correção já enviada, alteração de prazo de envio; O corretor designado receberá convite via notificação e e-mail, e poderá acessar a aba "Correções designadas" em Minhas avaliações.  
- **Designação da pessoa corretora de pontuação:** O gestor irá fazer a designação da ou das pessoas através do botão **Designação,** presente na tabela Lista de inscrições. O gestor escolhe quais campos do formulário o corretor pode ver (padrão “Abrir lista de campos”) e ele poderá ver os campos liberados e registrar o parecer da correção (no método técnico, com detalhamento da comissão em modal respeitando anonimato)  
- Gestores autorizados podem abrir o ambiente de correção em **somente leitura**, sem poder enviar a correção.  
- **Autoaplicação do resultado na correção** (avaliações não técnicas): Nos tipos de avaliação simplificada, documental e habilitação documental, o gestor pode, ao configurar a designação, marcar para autoaplicar o resultado nas inscrições ao enviar a correção. Também existe a ação em lote (“Autoaplicar nas designações de correção”), na lista de inscritos da fase de recurso;  
- **Resultados preliminar e final nas tabelas**: Nas tabelas Listas de inscrições e de avaliações das fases de recurso e da fase de avaliação em questão, passam a aparecer colunas de **resultado/nota preliminar** e **resultado/nota final** corrigida, no vocabulário de cada método de avaliação.

#### Oportunidades, avaliações e relatórios
- **Aplicação de resultados em massa na habilitação documental**: a lista de inscrições de fases  do tipo *habilitação documental* passa a ter o botão "Aplicar resultados das avaliações" (que já existia nos demais métodos), com modal nas abas "Por resultado" (Habilitado, Inabilitado e Não avaliada, com contagem de inscrições) e "Por inscrição" (lista de números de inscrição); os status de destino seguem a Configuração de status da fase, com os rótulos personalizados — exceto Rascunho, que não é oferecido.  
- **Reabrir uma ou mais avaliações**: na comissão de avaliação, o gestor pode reabrir uma ou mais avaliações enviadas, ou reabrir todas as enviadas de uma pessoa avaliadora. Na seleção, apenas as escolhidas passam para concluídas.  
- **Ocultar cronograma da oportunidade**: adiciona configuração na oportunidade para ocultar todas as datas das fases na página pública, na linha do tempo de acompanhamento da inscrição e nos avisos de prazo da ficha, mantendo as datas operacionais ativas para validações e gestão interna.  
- **Substitui o iframe legado (AngularJS) da aba Relatórios** da gestão de oportunidade por componentes Vue nativos, incluindo os gráficos estáticos e o construtor de gráficos personalizados (criar, editar, pré-visualizar e excluir)  
- **Adiciona filtro por tipo de proponente e por faixa/linha aos relatórios da oportunidade**, disponíveis como campos selecionáveis no construtor de gráficos e na exportação em CSV

#### Selos
- **Avaliação automática por selos**: o gestor pode indicar, em uma fase de avaliação, quais selos validam o proponente. Se a pessoa já tiver esses selos válidos no perfil, a inscrição é **dispensada automaticamente** daquela fase (marcada como “Dispensada por selos”) e segue para a próxima etapa, sem precisar de avaliador  
- **Selos validadores granulares e ocultos (LGPD)**: o selo passa a validar campos específicos do cadastro, com validade por campo, aviso de expiração, campos que invalidam o selo (com conditions do formulário quando couber) e concessão parcial na avaliação documental; campos sensíveis podem ficar ocultos conforme a política de visibilidade

#### Cadastro, buscas e API
- **Novos anexos no cadastro do agente** (também usáveis como campos `@` no formulário de inscrição): CPF, CNPJ, CNH, RG, passaporte, comprovante de residência, vínculo territorial, currículo, portfólio, certidões fiscal, trabalhista e de prestação de contas, além de comprovantes de raça/cor, pessoa com deficiência e comunidades tradicionais. Os arquivos ficam no perfil e acompanham a inscrição automaticamente  
- **Endereço opcional em Projetos e Oportunidades**: formulário de endereço na edição (BaseV2), persistência com geolocalização e exibição na página pública, no mesmo espírito do endereço de Espaços e Agentes.  
- **Filtros territoriais unificados nas buscas**: as cinco buscas públicas (agente, espaço, evento, projeto e oportunidade) passam a ter filtro de Estado e Município unificado. A variável de ambiente `EVENTS_FILTER_STATES_AND_CITIES` deixa de ter efeito e as novas `SEARCH_FILTER_STATES`/`SEARCH_FILTER_CITIES` permitem recortar resultados por território (com estados configurados, o seletor lista apenas esses estados); a API pública permanece sem restrição (detalhes no [UPGRADING.md](http://UPGRADING.md))  
- **Documentação navegável da API pública** em `/api/documentation`: página com os endpoints de leitura das entidades (Agentes, Eventos, Espaços, Projetos, Oportunidades), filtros, formatos e schemas de resposta, com opção de testar cada consulta no próprio navegador

#### Nova interface das entidades (BaseV2)
- Reorganiza as páginas públicas e de edição das entidades Agente, Espaço, Evento, Projeto e Oportunidade: abas alinhadas ao padrão da oportunidade, Administração como aba de topo, seção Sobre com descrição expansível, redes/links e portfólio, listagem detalhada de selos, além de blocos para pessoas colaboradoras, organizações vinculadas, espaços vinculados, projeto pai e conexões entre entidades.

### Melhorias
- Mostra um aviso na ficha de inscrição quando o agente principal está na lixeira, para quem consegue acessar a tela de acompanhamento;  
- Permite ao Super Administrador da Rede (`saasSuperAdmin`) trocar o agente vinculado à inscrição pela barra de ações da ficha, atualizando também o snapshot dos dados do proponente (`agents_data`) em todas as fases com o mesmo número;  
- Ajusta ícones, botões e campos do construtor de gráficos de relatórios para seguir o padrão visual da plataforma.

### Correções
- Na lista de inscritos, foi removida a coluna interna de preliminar que duplicava a média original  
- Corrige "Tipo de proponente" e "Faixa/Linha" que não apareciam como opções de campo no construtor de gráficos de relatórios  
- Corrige gráfico personalizado salvo nos relatórios que podia colidir ou ser sobrescrito por outro com os mesmos campos em uma oportunidade diferente  
- Corrige erro ao carregar os gráficos estáticos de relatórios em oportunidades sem avaliação técnica configurada  
- Corrige loop de redimensionamento nos gráficos dos relatórios que fazia a tela tremer continuamente  
- Corrige as cores das fatias dos gráficos de pizza nos relatórios  
- Corrige a impressão dos relatórios após a migração para templates Vue em fragmentos

### Melhorias não funcionais
- Adiciona testes automatizados para os filtros de tipo de proponente e faixa/linha e para a correção de duplicação de gráficos personalizados nos relatórios  
- No build Docker, o `pnpm install` deixa de usar `--frozen-lockfile`, permitindo resolver o lockfile na imagem quando necessário

## [7.8.27] - 2026-12-15
### Correções
- Corrige o erro 500 ao abrir a avaliação ou a ficha de uma inscrição cujo recurso foi devolvido a rascunho e enviado de novo: o reenvio fazia a inscrição de recurso apontar para ela mesma como próxima fase (`nextPhaseRegistrationId`), e a verificação de quem pode ver a inscrição e o recálculo das permissões seguiam essa sequência sem fim até estourar a pilha. O reenvio passa a deixar o recurso sem próxima fase, desfazendo também o vínculo com a inscrição removida, e a verificação de permissão e o recálculo passam a ignorar a inscrição que aponta para si mesma, de modo que dados já afetados deixam de derrubar a página
- Corrige a fase de avaliação sem inscrições em editais criados a partir de modelo, movendo a configuração de avaliação da fase sem formulário para a coleta de dados

## [7.8.26] - 2026-12-04
### Correções
- Corrige a aba Resultados da oportunidade que quebrava quando havia fases depois da publicação final (como recibo de premiação): a tela passa a identificar a fase de publicação final pelo marcador correto, em vez de assumir que ela é sempre a última da lista
- Corrige os cards de "Editados recentemente" no painel, que espremiam o título quando a tag de tipo (ex.: "Oportunidade") competia por espaço no header em carrossel de 3 colunas: a tag passa a ficar só como ícone e fora do fluxo do flex, liberando a largura do título
- Corrige o carrossel de "Editados recentemente" que, ao navegar, deixava o card anterior vazar por cima da sidebar do painel: o viewport volta a usar `overflow: hidden`

## [7.8.25] - 2026-11-27
### Melhorias
- A fase de recurso passa a ter o status "Deferido parcialmente", com o mesmo comportamento do Deferido: a inscrição avança para a fase seguinte e aparece como selecionada na publicação final. O status vem desabilitado e é ativado pelo gestor na configuração de status do recurso; aparece no filtro, na aplicação de resultados em lote, nas planilhas e nas notificações ao proponente
- Na lista de inscritos, o campo "Dados bancários" passa a aparecer em colunas separadas (tipo de conta, banco, agência e conta) e já vem visível por padrão; a planilha exportada segue o mesmo formato legível, em vez do bloco único anterior
- Na lista de inscritos, ao tirar uma inscrição de Selecionada, passa a exibir um modal de confirmação avisando que dados das fases seguintes (inclusive prestação e pedidos de execução) serão removidos

### Correções
- Corrige textos fixos em português na ficha de inscrição em PDF (títulos, rótulos, endereço e "Sim"/"Não") e no aviso da janela "Salvar modelo", que agora podem ser traduzidos
- Corrige cabeçalhos, placeholders e mensagens de avaliação/planilha/importador que não eram traduzidos por domínio incorreto em `i::__` ou por interpolação dentro da msgid
- Corrige o catálogo `es_ES`: completa strings faltantes (incluindo "Deferido parcialmente" e textos de cotas/publicação), corrige traduções erradas (nomes de comunidades tradicionais, "estatus"→"estado", "Hora de atualização") e unifica "linguagem" como "tipo de evento", o que também faz a planilha de exemplo do importador de eventos voltar a ser reconhecida em espanhol
- Corrige a listagem de espaços que quebrava quando um campo de seleção múltipla (como acessibilidade física) estava vazio no cadastro: a leitura passa a tratar valor vazio com segurança e mantém o formato antigo separado por `;`
- Corrige a desqualificação de inscrição (sair de Selecionada) que podia deixar fichas órfãs e ponteiros `next`/`previous` quebrados entre fases: o sync passa a limpar os ponteiros ao remover a inscrição e a cascatear a remoção para prestações encadeadas; a publicação final deixa de usar rascunho de prestação/execução como fonte do resultado publicado
- Corrige a saída de Selecionada na publicação final, que mantinha pedidos de execução abertos mesmo sem seleção: os pedidos vinculados passam a ser removidos junto com a mudança de status
- Quem já tinha colunas salvas do formato antigo de "Dados bancários" passa a ver as novas colunas sem precisar reconfigurar a tabela
- Corrige o campo de tabela do formulário de inscrição que não cabia na coluna do formulário: a tabela transbordava para baixo da coluna lateral, que capturava o clique e impedia o preenchimento das últimas colunas; a tabela passa a rolar horizontalmente dentro do campo
- Corrige telas da gestão que mostravam o vocabulário fixo do método em vez do rótulo de status configurado na fase: a lista de avaliações, a janela "Aplicar resultados das avaliações" dos métodos contínuo e simplificado, o resultado consolidado da inscrição, a lista de inscrições da API e o resumo de avaliações da fase. Um status renomeado na fase de recurso continuava aparecendo como "Negado" para a gestão, enquanto o avaliador e o proponente já viam o nome configurado
- Corrige a lista de inscrições e a planilha exportada para quem gerencia o edital, que deixavam de fora inscrições ainda sem a permissão de leitura registrada pelo processamento em segundo plano; ao abrir a lista ou gerar a planilha, a permissão de leitura de quem controla a fase passa a ser registrada na hora nas inscrições que ainda não a têm, sem alterar o que proponentes, avaliadores e demais usuários veem

## [7.8.24] - 2026-11-19
### Melhorias
- Atualiza o PHP para a versão 8.3.37, com as correções de segurança recomendadas pelo próprio PHP

## [7.8.23] - 2026-11-18
### Correções
- Endurece a decodificação de metadados usados em cotas e desempates
- Passa a serializar jobs de e-mail em formato JSON
- Força transporte de callback Opauth via sessão
- Torna estável o desempate na redistribuição de comissões de avaliação
- Corrige a abertura de pedido na fase de execução, que recusava proponentes cuja inscrição foi feita com outro agente da conta: o pedido passa a poder ser aberto por quem controla o agente responsável pela inscrição, a mesma regra do acompanhamento, e quem não tem vínculo com a inscrição continua sem acesso
- Corrige a avaliação de recurso em que o avaliador via todos os campos de "Dados informados no formulário" da fase pai, mesmo com a lista de campos visíveis liberando só alguns: o filtro só era aplicado quando a pessoa já tinha `viewUserEvaluation` na inscrição da fase pai, o que não vale para quem avalia apenas o recurso; a ficha da avaliação passa a respeitar essa lista também nesse caso, e os valores não liberados deixam de ser injetados no formulário (gestores com `@control` continuam vendo tudo)
- Corrige a exibição do aviso "*obrigatório" nos campos do tipo caixa de verificação, tanto na prévia quanto no preenchimento do formulário de inscrição
- O seletor de datas (`mc-datepicker`) passa a usar o idioma da instalação (`$MAPAS.config.locale`) em vez de ficar sempre em pt-BR, e os nomes dos dias da semana deixam de ser fixos em português
- Corrige a concessão e a remoção de selos por tipo de proponente e por categoria na publicação/despublicação do resultado e na mudança de status da inscrição: quando a inscrição tinha tipo ou categoria sem chave correspondente em `proponentSeals`/`categorySeals`, o PHP acessava propriedade inexistente e a operação falhava; a aplicação e a remoção dos selos passam a ocorrer só quando a chave existe, e `applySeal`/`removeSeals` ignoram listas nulas ou vazias

## [7.8.22] - 2026-11-11
### Correções
- Corrige os campos de tabela/planilha (`custom-table`) na exportação e na tabela da lista de inscrições, que apareciam vazios, como `Array` ou `[object Object]`: os dados passam a mostrar os nomes das colunas e os valores de cada linha, preservando a ordem configurada e valores zero
- Atualiza o Node.js da imagem Docker para a linha 22 e exige a versão 22.23.4 ou superior nessa linha, incorporando a correção da vulnerabilidade CVE-2026-111497 no decodificador Brotli
- Preserva as versões das dependências no build Docker com instalação pelo pnpm usando o lockfile congelado
- Corrige a geração de modelo e de edital a partir de modelo com fase de recurso: o metadado `appealPhase` era copiado com o ID do edital de origem (e o recurso podia ficar com `parent` na 1ª fase em vez da fase de mérito), o que fazia a configuração do formulário e a árvore de fases apontarem para outro edital — inclusive entre subsites no SaaS; o recurso passa a ser clonado com `parent` na fase de mérito correspondente e o vínculo `appealPhase` é religado para essa nova fase, inclusive quando o recurso está na fase de publicação (`isLastPhase`)
- Corrige a importação de oportunidades para respeitar o filtro `appealPhases`: com a opção desmarcada, fases de recurso presentes no JSON deixam de ser criadas
- Corrige a duplicação de oportunidades com fase de recurso: além do remap de `parent`/`appealPhase`, o `clone` shallow compartilhava a coleção EAGER `__metadata` com a origem, então o vínculo da cópia não era gravado em `opportunity_meta`; a cópia recarrega as metas após o insert e grava `appealPhase` como linha própria
- Corrige a duplicação de oportunidades com fase de recurso: a cópia mantinha o metadado `appealPhase` e o `parent` do recurso apontando para o edital de origem, o que fazia a validação de datas do recurso usar a árvore errada; o recurso passa a ser clonado com `parent` na fase de mérito correspondente da cópia e o vínculo `appealPhase` é religado para essa nova fase
- Corrige a duplicação de oportunidades que terminava em erro 500 ao reescrever os campos visíveis para o avaliador: o remapeamento usava um método `private` de outro trait e não enxergava o mapa de campos da cópia; o remapeamento passa a rodar no próprio duplicador
- Corrige o modal "Configurar campos editáveis", que travava a data limite assim que havia campos selecionados: o gestor volta a conseguir estender/reabrir o prazo perdido do proponente
- Corrige os campos visíveis para o avaliador em editais com fase de recurso: a configuração passava a depender de quem acessava, e gestores e administradores viam em "Configurar campos visíveis para os avaliadores" todos os campos marcados enquanto o parecerista recebia apenas o que estava gravado; a configuração passa a valer igualmente para todos, o recurso nasce com uma cópia da configuração da etapa avaliada e a gestão pode editar e persistir essa cópia na fase "Resposta do recurso"

### Melhorias
- Na busca de eventos, ajusta a visualização dos administradores que passam a ver a aba Tabela, com listagem em colunas e exportação de planilha, no mesmo padrão de agentes, espaços, projetos e oportunidades
- Na gestão de usuários, ajusta a ficha do usuário que passa a ver a aba Avaliações: mostra as fases em que a pessoa avalia (como em Minhas avaliações) e lista as avaliações iniciadas, concluídas e enviadas
- Na gestão de usuários, os cards da aba Agentes passam a exibir o ID do agente, como na listagem pública

## [7.8.21] - 2026-10-28
### Correções
- Corrige o botão "Baixar Anexos (ZIP)" para incluir todos os anexos das fases de coleta de dados da inscrição, organizados por fase e respeitando as permissões de acesso
- Corrige o alinhamento do menu principal no cabeçalho, que havia sido deslocado para a esquerda na versão 7.8.17, restaurando sua distribuição central entre o logo e os botões de acesso
- Corrige os campos visíveis para o avaliador, que deixavam o parecerista sem ver a ficha da inscrição inteira enquanto gestores e administradores viam tudo: em editais criados a partir de modelo ou por duplicação, a configuração era copiada com as referências aos campos do edital de origem, que não existem no edital novo, e a tela gravava a marcação como valor booleano, forma que o PHP aceitava e o JavaScript da ficha recusava; as referências passam a ser reescritas para os campos da cópia, em todas as fases, preservando o que estava marcado e o que estava desmarcado, e a marcação passa a ser gravada e lida de forma consistente
- Corrige a opção "Exibir detalhamento da avaliação anterior para avaliadores do recurso" na configuração da fase de recurso, que não era salva em fases sem a configuração gravada, passando a exibir o valor padrão já utilizado pelo sistema

### Melhorias
- Ajusta colunas da tabela e planilha de inscritos

## [7.8.20] - 2026-10-20
### Correções
- Corrige a exportação da planilha de inscritos para campos do tipo `addresses` (ex.: "Endereço do espaço"), que gerava a coluna vazia mesmo com dados salvos na inscrição
- Corrige a pergunta "Vai concorrer às cotas?", que já vinha marcada como "Não" e deixava a pessoa enviar a inscrição sem perceber que precisava responder. Agora a pergunta começa sem resposta e, quando habilitada na oportunidade, é obrigatória para enviar a inscrição
- Corrige a lista de erros ao lado da inscrição, que não mostrava a pergunta "Vai concorrer às cotas?" quando ela estava sem resposta
- Corrige a edição da inscrição pelo suporte: quem tinha só permissão de visualizar conseguia alterar campos. Agora a alteração é recusada com um aviso claro

### Melhorias
- Atualiza o PHP para a versão 8.3.36, com as correções de segurança recomendadas pelo próprio PHP
- Permite liberar a pergunta "Vai concorrer às cotas?" para o suporte e para a edição de campos pelo proponente
- Deixa a suíte de testes mais rápida e evita que um teste interfira no seguinte
- Mostra a resposta da pergunta "Vai concorrer às cotas?" na ficha da inscrição
- Mostra um aviso na configuração do formulário, ao habilitar a pergunta "Vai concorrer às cotas?", explicando que o sistema já inclui essa pergunta e que não é preciso criar outro campo igual

## [7.8.19] - 2026-10-15
### Correções
- Corrige a oportunidade criada a partir de modelo, que herdava o subsite do modelo: a oportunidade e todas as suas fases passam a ser criadas no subsite atual, onde o usuário está criando
- Corrige a oportunidade criada a partir de modelo com resultado publicado, que já nascia com o resultado publicado: a oportunidade e suas fases passam a ser criadas com a publicação do resultado desmarcada

## [7.8.18] - 2026-10-15
### Correções
- Corrige a configuração de status da fase, que não era respeitada no formulário do avaliador: status desabilitados (como "Negado" na fase de recurso) continuavam sendo oferecidos e nomes renomeados não apareciam. Os formulários das avaliações simplificada e contínua e o chat da fase de recurso passam a listar apenas os status habilitados na fase, com o nome configurado, e o envio da avaliação com status desabilitado, Rascunho ou Pendente passa a ser recusado

## [7.8.17] - 2026-10-09
### Correções
- Corrige o aviso "Não foi possível salvar", que ficava na tela até o clique em fechar, passando a sumir sozinho depois de alguns segundos, como as demais mensagens
- Corrige erro 500 no relatório de oportunidades com avaliação técnica quando havia inscrições sem nota concluída, passando a considerar apenas notas concluídas no gráfico de faixas de nota e na exportação em CSV
- Corrige o login de usuários donos de muitos agentes e espaços, que demorava mais de 30 segundos e terminava em erro 500: os avisos de agentes e espaços sem atualização há muito tempo passam a ser gerados em segundo plano, por um job, em vez de durante o login
- Corrige a geocodificação do endereço internacional (`international-address-form`): as linhas de endereço não disparavam a busca no Nominatim, que só rodava ao trocar estado ou cidade, normalmente antes de digitar a rua; o pin ficava no centro da cidade ou em (0,0). Agora a busca também roda ao digitar o endereço, 1,5 s depois da última tecla
- Corrige o salvamento da configuração do formulário de fases que não são a oportunidade principal, em especial a fase de recurso: o sistema exigia descrição curta e tipo, campos que só existem no edital, e o salvamento falhava com "A descrição curta é obrigatória" e "O Tipo é obrigatório"; a descrição curta continua obrigatória só na oportunidade principal, e a fase de recurso deixa de exigir tipo

### Melhorias
- Ajustar o espaçamento dos elementos do header para melhorar a exibição e a organização das informações apresentadas

## [7.8.16] - 2026-10-06
### Correções
- Corrige a exibição do plano de metas para aparecer somente quando habilitado e na última etapa visível da inscrição, inclusive com etapas condicionais por categoria, tipo de proponente ou faixa e na tela de suporte
- Padroniza a ordem das opções ao adicionar e editar campos e anexos do formulário de inscrição: obrigatoriedade e condicionamento passam a aparecer depois das configurações de tipo e antes das categorias, faixas e tipos de proponente
- Corrige a publicação automática do resultado agendada para o minuto atual: como o campo de horário não tem segundos, o horário já tinha passado no momento do salvamento e a publicação não era agendada; agora, quando a data ou a publicação automática é alterada e o horário passou há até 10 minutos, o resultado é publicado imediatamente
- Corrige a listagem de oportunidades em que o botão "Editar" não aparecia em alguns editais, mesmo para quem pode editá-los
- Corrige a ficha de inscrição em que textos longos sem espaço, como links, ultrapassavam a largura da página e cortavam os campos

### Melhorias
- Na configuração de publicação de resultados, impede salvar data e horário no passado, exibindo um aviso com botão para usar um horário sugerido, e mostra uma orientação com a data e o horário atuais como exemplo para agendar a publicação automática
- Faz ajustes de visibilidade de metadados de projetos e agentes

## [7.8.15] - 2026-10-02
### Correções
- Corrige a edição aberta de campos da inscrição quando o edital tem avaliação técnica com bônus de pontuação: ao salvar um campo do formulário, o sistema recalcula e grava o bônus na mesma operação, a trava tratava esse metadado como alteração do proponente e desfazia o salvamento; a trava passa a valer só para campos do formulário (`field_*`)
- Corrige o agendamento da publicação automática do resultado na fase de recurso: quando a fase de recurso é criada diretamente no edital publicado, o job de publicação do resultado deixava de ser agendado e o resultado nunca era divulgado automaticamente; o gate de agendamento passa a considerar o status da oportunidade raiz (edital publicado) em vez do pai imediato
- Corrige a exportação da planilha de inscrições: a coluna "Critérios de desempate" saía com cabeçalho mas vazia em todas as linhas; passa a trazer o mesmo texto da tabela de inscrições ("critério: valor"), um critério por linha, com o valor do critério de data de envio formatado como data legível
- Corrige o layout das opções do campo "Tipo" na configuração de bônus de pontuação (avaliação técnica), que ficavam em linha única e estouravam a borda do card; as opções passam a quebrar linha dentro do card
- Mantém o nome automático da fase de recurso sincronizado com a fase de avaliação ou coleta de origem e corrige nomes antigos nas listas de inscrições, preservando nomes personalizados
- Ao enviar um arquivo maior que o tamanho permitido, o campo de anexo passa a exibir o motivo da recusa, em vez de uma mensagem de erro vermelha e sem texto, e informa que o arquivo excede o limite em vez de dizer que nenhum arquivo foi enviado
- Corrige erro de chave duplicada que interrompia a criação de oportunidade a partir de modelo: a configuração de avaliação vinculada a uma fase deixava de ficar na fase e era desviada para a oportunidade principal
- Corrige as cópias geradas a partir de modelo que saíam com fases sem tipo e sem exibir os campos: os metadados de cada fase passam a ser copiados fielmente do modelo, sem perdas e sem valores padrão gravados como dado
- Corrige a duplicação de oportunidades, que gerava uma fase de avaliação a mais na cópia: a fase clonada herdava a configuração de avaliação da origem; a cópia passa a manter a mesma estrutura de fases da origem, com configurações de avaliação próprias
- Ajusta o controle de acesso da API na consulta de entidades, alinhando filtros e ordenação às permissões de visualização de dados do usuário

### Melhorias
- Renomeia a seção "Etapa suplementar" para "Etapa de recurso" e padroniza o tamanho do título com as demais seções da configuração de fase de avaliação
- As seções "Selos certificadores" e "Adicionar textos explicativos das avaliações" passam a carregar recolhidas por padrão na configuração de fases
- Adiciona o botão "Editar" à esquerda de "Acessar" na listagem de oportunidades para usuários autenticados com permissão de edição, com disposição responsiva dos botões

## [7.8.14] - 2026-09-25
### Correções
- Implementa db-update que corrige dados legados das etapas de inscrição dos editais: campos e anexos sem etapa são associados a uma etapa existente (ou a uma nova, quando não houver) e etapas vazias duplicadas são removidas
- Deixa de exibir o título "Publicação de Resultados" nas fases de coleta de dados e na fase de publicação final do resultado de editais de fluxo contínuo sem data final; nas fases de avaliação, o título e os checkboxes de publicação de pareceres/nomes permanecem
- Corrige a exportação da planilha da tabela de agentes, que gerava cabeçalhos quebrados com expressões técnicas (ex.: `terms?.area?.join('...')`, `type.name`) e deixava Área de atuação e Tipo de agente vazios; a planilha passa a trazer exatamente as colunas visíveis/selecionadas na tabela, com os títulos corretos e os dados preenchidos

### Melhorias não funcionais
- Adiciona o template hook `opportunity-basic-info-information-fields`, com sufixo `end`, para permitir que plugins e temas incluam campos após a descrição longa na edição de oportunidades

## [7.8.13] - 2026-09-17
### Correções
- Na redistribuição de avaliações, aplica inclusões manuais antes do balanceamento e ordena de forma estável (`num`, `id`)
- Corrige desempate por campos agent-owner/collective resolvendo o tipo real do metadado do agente
- Na lista de inscrições da 1ª fase, a coluna Pontuação deixa de sumir quando o edital tem fase técnica posterior
- Na planilha de inscritos, os cabeçalhos dos campos do formulário voltam a usar o título (label) em vez de `field_*`

### Melhorias
- Facilita a reordenação de colunas no entity-table com auto-scroll e indicador visual ao arrastar
- Padrão de colunas do entity-table por contexto (`@control` na entidade); listagens gerais com saasSuperAdmin
- Define padrão inicial de sistema para a tabela de inscrições (sem `field_*`) quando ainda não há padrão salvo
- Exibe "Sim"/"Não" na coluna e na planilha para "A inscrição está concorrendo por cotas?" (`appliedForQuota`)

## [7.8.12] - 2026-09-16
### Correções
- Ajusta o controle de acesso da API pública para restringir a consulta de inscrições e informações associadas a usuários não autenticados.
- Corrige a exportação de planilha da lista de avaliações, que ignorava as colunas escolhidas em "Selecionar dados" e gerava sempre o mesmo conjunto fixo, passando a trazer exatamente as colunas selecionadas com os respectivos dados, inclusive os campos do formulário de inscrição

## [7.8.11] - 2026-09-10
### Correções
- Na limpeza de assets órfãos, preserva templates Angular em `html/` e invalida caches Redis zumbis (`ASSET_URL`/`publishAsset` apontando para arquivo inexistente), evitando 404 no form-builder; o cron deixa de engolir stderr para que falhas e invalidações apareçam no log do container

## [7.8.10] - 2026-09-09
### Correções
- Mantém visíveis, após recarregar a página, os filtros individuais configurados para cada pessoa avaliadora na distribuição das avaliações
- Corrige erro que impedia a exportação de planilha de inscritos funcionar corretamente 

## [7.8.9] - 2026-09-02
### Correções
- Na prévia do formulário de inscrição, restaura os seletores de categoria, tipo de proponente e faixa e faz as etapas condicionais acompanharem a seleção, mantendo a navegação em uma etapa válida quando ela muda
- Impede que a limpeza de assets órfãos apague templates HTML ainda referenciados no cache (ex.: `edit-box.html` do form-builder/embedTools), passando a proteger `.html`/`.htm` e chaves Redis de `publishAsset`

## [7.8.8] - 2026-09-01
### Correções
- Corrige falha no build Docker do CI com pnpm 10 (ERR_PNPM_IGNORED_BUILDS), aprovando os build scripts necessários e fixando a versão do pnpm

## [7.8.7] - 2026-09-01
### Correções
- Corrige os filtros de período de inscrição nas listas de oportunidades para enviar o timestamp completo (YYYY-MM-DD HH:mm) em vez de apenas a data, classificando corretamente as inscrições abertas, futuras e encerradas
- Corrige ocultação do resumo do agente ao desmarcar campo visível para avaliadores

### Melhorias
- Ajusta tamanho dos cards da seção "Em destaque" na página inicial
- Ajusta tamanho dos cards da seção "Editados recentemente" no painel de controle
- Nova flag opcional (AGENTS_REQUIRED_DOCUMENTS_BY_TYPE) para exigir CPF em agentes Individuais e CNPJ em agentes Coletivos em todo salvamento, com os formulários marcando o campo obrigatório conforme o tipo; desativada por padrão
- Modal de criação de agente exibe automaticamente CPF/CNPJ conforme o tipo quando a flag está ativa (sem *obrigatório, padrão hide-required dos modais de criação)
- Torna colapsáveis as seções de textos explicativos e selos na config de avaliação

## [7.8.6] - 2026-08-13
### Correções
- Corrige erro que podia interromper o carregamento da página quando a data de um selo de verificação estava em branco
- Envolve textos hardcoded em funções de tradução em telas BaseV1, componentes Vue e confirmações em JavaScript
- Completa as traduções em espanhol (es_ES) com as strings novas

### Melhorias
- Permite aplicar um status do resultado da avaliação a uma lista específica de inscrições, nos métodos técnico, simplificado, documental e contínuo
- Passa a limpar automaticamente arquivos antigos de CSS, JavaScript e imagens publicados que ficavam acumulados no servidor, sem remover nada que ainda está em uso

### Melhorias nos selos validadores
- Mostra o **status de cada campo** do selo (válido, prestes a vencer, vencido etc.) na ficha e no formulário de avaliação, para o avaliador entender o que está ok e o que precisa de atenção
- Permite **concessão parcial do selo** na avaliação documental: o selo pode ser aplicado só aos campos que passaram, conforme os invalidadores configurados
- Permite configurar **condições nos invalidadores**: um documento só é exigido quando o proponente responde de determinado jeito no formulário (por exemplo, só pedir comprovante de PCD se a pessoa se declarar PCD)
- A **concessão de selos após a avaliação documental** também respeita essas condições: invalidadores relevados (condição não aplicável à inscrição) não impedem a concessão do selo
- Avisa o gestor quando o formulário da inscrição ainda **não tem os campos** necessários para a validação automática por selos funcionar
- Inclui coluna, filtros e indicação de isenção por selos na tabela e na planilha de avaliações
- Exibe corretamente os anexos `@` do agente na inscrição, na edição do perfil, na single e nas listagens/planilhas (com link para download)

### Correções
- Na redistribuição de avaliações, inclusões manuais passam a contar na carga pendente do comparador antes da distribuição automática (e a ordem das inscrições fica estável por `id`), evitando que o mesmo avaliador receba a próxima inscrição por acaso
- Na avaliação documental, o link de download do arquivo não cobre mais o campo inteiro: clicar no campo abre o formulário de avaliação e clicar no nome do arquivo continua baixando
- Corrige erro que podia interromper o carregamento da página quando a data de um selo de verificação estava em branco

## [7.8.5] - 2026-08-06
### Correções
- Exibe todas as mensagens retornadas pelo backend quando o salvamento de uma entidade falha por validação, incluindo erros de campos ocultos ou somente leitura
- No e-mail de solicitação de exclusão de conta, as quebras de linha da mensagem aparecem corretamente, sem mostrar códigos HTML
- Na edição do agente, o aviso de campos obrigatórios fica alinhado com os demais avisos e cards da página
- Após publicar, despublicar, excluir ou recuperar uma entidade no painel, o status na tela é atualizado de imediato

### Melhorias
- Ajusta tamanho dos cards da seção "Oportunidades do momento" na página inicial
- Quando a conta é excluída de forma parcial ou permanente, a pessoa recebe um e-mail confirmando o que foi feito
- Melhora a aparência e a organização do bloco de e-mail e senha na página de detalhes do usuário
- Por padrão, se o perfil ainda não estiver completo, a pessoa é direcionada para terminá-lo antes de seguir no sistema

## [7.8.4] - 2026-08-04
### Correções
- Corrige a configuração do formulário da fase de recurso para criar a etapa inicial automaticamente e exibir corretamente a obrigatoriedade de campos e anexos ao editá-los
- Torna idempotente o db-update que cria índices em diversas tabelas, evitando erro no boot quando os índices já existem
- Inclui a fonte ElegantIcons no BaseV2 para que o publish de assets a disponibilize em `/assets/fonts/`, evitando ícones quebrados no EmbedTools (form-builder)
- Corrige login via Google que não salvava o nome do usuário no perfil, por não solicitar o escopo de perfil na autenticação
- Corrige a opção de obrigatoriedade ao adicionar campos e anexos sucessivos no formulário de inscrição, evitando que o próximo item apareça marcado como obrigatório por causa da configuração anterior
- Corrige erro na ficha do agente ao listar agentes relacionados quando o mesmo grupo tem convite pendente e relação ativa
- Corrige visualização mobile da aba 'Inscrições e Resultados' na edição da oportunidade

### Melhorias
- Adiciona teste automatizado para evitar que volte a quebrar a listagem de agentes relacionados com convite pendente

## [7.8.3] - 2026-07-30
### Correções
- Corrige o overflow da comissão de avaliação na fase de recurso, evitando que botões internos fiquem com largura estourada
- Mantém o botão "Salvar e publicar" visível em oportunidades em rascunho que já possuem configuração de método de avaliação
- No envio de denúncia e contato/sugestão, retorna erro em JSON quando o captcha é inválido ou ausente, em vez de falha genérica
- Corrige a configuração do formulário da fase de recurso para criar a etapa inicial automaticamente e exibir corretamente a obrigatoriedade de campos e anexos ao editá-los

### Melhorias
- Permite enviar o contato/sugestão ao dono da entidade e aos agentes do grupo "Administrado por", via configuração `suggestion.sendToEntityAdmins`
- Adiciona testes automatizados do módulo CompliantSuggestion e da regressão do botão "Salvar e publicar"

## [7.8.2] - 2026-07-24
### Correções
- O botão Voltar da tela de avaliação leva de volta à lista de onde a pessoa veio (lista completa da gestão ou lista do avaliador), mesmo depois de trocar de inscrição pelo menu lateral
- No menu lateral da avaliação, os links continuam apontando para o avaliador certo quando um gestor navega em nome de outra pessoa
- Se a pessoa abrir a avaliação da própria inscrição, o sistema mostra um aviso e bloqueia o formulário
- Na lista de um avaliador específico, aparecem só as avaliações dele — mesmo que essa pessoa também seja gestora do edital
- Impede salvar avaliação em inscrição que não foi atribuída à pessoa, e também impede o proponente de avaliar a própria inscrição; o gestor ainda pode editar uma avaliação já feita por outro avaliador
- Na tabela de avaliações, o link abre a avaliação do avaliador daquela linha, evitando que o gestor acabe criando avaliação em nome próprio por engano
- Ajusta as cores do status no acompanhamento da inscrição para bater com a legenda oficial: Pendente e Rascunho em preto, Inválida em roxo, Não selecionada em vermelho, Suplente em laranja e Selecionada em verde
- Impede que um campo numérico deixado em branco seja salvo como zero, o que fazia o sistema achar que havia valor preenchido
- Mostra corretamente o valor zero (0) na inscrição, em vez de aparecer como “campo não informado”
- Corrige erro de renderização na galeria de vídeos ao editar o título, quando o popover montava o formulário antes de `newData` existir

### Melhorias
- Ao adicionar ou trocar um avaliador na comissão, avisa se a pessoa também está inscrita no edital e que não avaliará a própria inscrição
- Deixa esse aviso mais visível e fácil de entender nos cards da comissão de avaliação
- No campo numérico do formulário, permite escolher se o zero é aceito e limitar a quantidade mínima e máxima de dígitos
- Adiciona testes automatizados para o aviso de inscrição própria do avaliador
- Adiciona testes automatizados para as regras do campo numérico (aceitação do zero e quantidade de dígitos)
- Adiciona testes automatizados para o bloqueio de avaliação indevida e de autoavaliação
- Adiciona testes de regressão para a lista do avaliador, o aviso na autoavaliação, o botão Voltar e a navegação correta

### Melhorias não funcionais
- Adiciona hook `evaluationMethod.distributionComparator` para permitir que temas personalizem a ordem de prioridade dos avaliadores durante a redistribuição de comissões

## [7.8.1] - 2026-07-21
### Melhorias
- Melhora a exportação do PDF de inscrição para exibir campos de endereço e tabela em formato legível
- Melhora a exportação do PDF de inscrição para exibir links e arquivos de agente de forma legível
- Melhora o uso de modelos de oportunidades para criar novas oportunidades sem copiar as datas das fases

### Correções
- Ordena os cards do painel (inscrições recentes, oportunidades abertas e avaliações disponíveis) do mais recente para o mais antigo
- Corrige warning de variável indefinida (`$committee_where`) no repositório de avaliações quando a comissão não é informada
- Corrige campos condicionais do formulário de inscrição quando o campo pai é um `checkboxes`, considerando o valor esperado dentro do array marcado
- Corrige a listagem de fases da oportunidade para exibir corretamente fases de avaliação na configuração
- Corrige o cálculo do bônus de pontuação para campos de múltipla escolha (`checkboxes`) quando configurados com `eligibleValues`, aplicando apenas o bônus correspondente às opções efetivamente selecionadas
- Corrige avisos de validação do monitoramento que apareciam indevidamente na fase de inscrição
- Corrige exportação de campos multiselect do plano de trabalho para evitar valores "Array | Array"
- Corrige o carregamento da configuração de cotas em oportunidades antigas sem regras de cotas cadastradas.
- Corrige erro na configuração de formulário causado por valores numéricos salvos como texto em campos de limite de opções, linhas e arquivos
- Corrige a validação da resposta do recurso para impedir concluir ou enviar avaliação contínua sem selecionar o status da inscrição
- Corrige o importador de eventos para aceitar eventos noturnos que ultrapassam a meia-noite (ex.: das 18h às 3h)
- Impede o reprocessamento de uma mesma planilha no importador de eventos para evitar duplicações silenciosas
- Reverte as alterações do importador de eventos quando ocorre falha durante a importação, evitando eventos parcialmente criados
- Amplia os tipos de CSV aceitos no importador de eventos para contemplar variações enviadas por diferentes navegadores
- Atualiza a biblioteca de leitura de planilhas do importador de eventos para uma versão mantida ativamente
- Melhora as mensagens de erro exibidas ao usuário durante o processamento da planilha de eventos

## [7.8.0] - 2026-07-02
### Novas Funcionalidades
- Módulo de **fase de execução** para acompanhar projetos aprovados após o resultado. O agente contemplado pode abrir pedidos de alteração (data, orçamento, local etc.), cada um avaliado por uma comissão. Os pedidos ficam registrados no histórico e não atrapalham as fases seguintes de prestação de informações
- Na fase de execução, os pedidos aparecem na **ficha da inscrição**, na **linha do tempo** e na **lista do gestor** — com identificação, número da inscrição original e ordem de criação. O gestor cria a fase por um modal simples e monta o formulário livremente, sem categorias fixas
- **Bônus de pontuação configurável** na avaliação técnica, com regras por políticas afirmativas em percentual ou pontos fixos, teto máximo, exibição em tabelas e exportações, e compatibilidade com configurações antigas
- Permite tornar a **foto de perfil obrigatória** em agentes, espaços, projetos, eventos e oportunidades, configurável por variáveis de ambiente em cada tipo de entidade
- Adiciona botão para **duplicar campos** do formulário de inscrição, logo abaixo do original
- Adiciona botão para **duplicar anexos** do formulário de inscrição, copiando também o arquivo modelo

### Melhorias no Plano de Metas e Monitoramento
- Amplia o **Plano de Metas e Monitoramento** com dezenas de campos novos e configuráveis para planejar metas e entregas (período, orçamento, equipe, comunicação, acessibilidade, comunidades, receita, evidências etc.) e registrar o que foi executado no acompanhamento
- Permite ao gestor escolher quais campos são obrigatórios e tornar o **segmento artístico-cultural** configurável por oportunidade
- Adiciona **tutorial passo a passo** no preenchimento do plano, da meta e de cada entrega
- Permite **limitar a duração máxima do projeto** (em meses) e o **número máximo de entregas** por meta
- Salva o plano de metas junto com as ações de salvar, salvar e sair e enviar a inscrição, sem botão separado de salvar meta
- Mantém a **mesma ordem de campos** na inscrição, na visualização, na avaliação e na exportação
- Exibe campos do plano na **ficha de avaliação** e inclui planejamento e monitoramento na **exportação das inscrições**
- Usa formato de **moeda** nos campos de valores do monitoramento
- Melhora as **validações de campos obrigatórios** conforme o que o gestor configurou na oportunidade
- Preserva o **detalhamento de coautoria** ao salvar o plano
- Corrige avisos de monitoramento que apareciam indevidamente já na fase de inscrição
- Corrige exportação de campos de múltipla escolha que exibiam valores estranhos na planilha
- Corrige envio de **arquivos nas entregas** do plano de metas

### Melhorias nas avaliação
- Implementa visualização das datas de recurso no step vertical de fases
- Adiciona configuração para exibir ou ocultar o detalhamento da avaliação anterior na fase de recurso
- Exibe o detalhamento da avaliação da fase anterior para avaliadores da fase de recurso
- Adiciona **números sequenciais nos avaliadores** das comissões, na interface, na tabela e na planilha de avaliações, com atualização automática em editais já existentes
- Permite buscar avaliadores por ID do agente no formato #ID e por e-mail do usuário ao adicioná-los ou substituí-los nas comissões de avaliação

### Melhorias
- Adiciona campo de busca para encontrar colunas por palavra-chave nas listagens em tabela das entidades
- Permite ao saasSuperAdmin ordenar globalmente as colunas das tabelas que utilizam o entity-table, por meio de drag and drop
- Suprime o campo RG do cadastro do agente e dos campos @, renomeia o CPF para **CPF / Carteira de Identidade Nacional (CIN)** e remove campos bancários da lista de campos @ do agente
- Impede que usuários autenticados **menores de 18 anos** enviem mensagens de contato pelas páginas das entidades
- Ordena alfabeticamente as opções de tipos de campos na lista de campos @
- Ajusta exportação da planilha para organizar as colunas segundo a ordem definida pelo saasSuperAdmin
- Melhora a exibição do botão Minha conta no header para exibir o nome do perfil do agente responsável logado
- Adiciona configuração para exigir foto de perfil do agente coletivo vinculado na inscrição para proponentes do tipo coletivo e pessoa jurídica
- Permite criar agentes no fluxo de inscrição de oportunidades respeitando as permissões: agente individual apenas para administradores e agente coletivo para usuários comuns quando exigido pela inscrição
- Adiciona campos de CNPJ e minicurrículo à listagem de pessoas dos formulários de inscrição, com validação de CPF e CNPJ
- Melhora a performance da criação de oportunidades a partir de modelos ao reduzir salvamentos repetidos de fases e metadados
- Melhora a listagem de modelos ao identificar corretamente quais são oficiais pelo selo verificado

### Correções
- Corrige aviso de chave indefinida no campo de avatar do formulário de inscrição quando a obrigatoriedade está desativada
- Corrige verificação de avatar obrigatório para não atrapalhar a criação de agente novo na inscrição
- Evita erro ao selecionar inscrições de proponente coletivo para fases posteriores quando a oportunidade não utiliza vínculo com agente coletivo e não há selo configurado
- Aplica texto de internacionalização faltante no componente opportunity-registration-table
- Corrige acento faltante no texto "Gênero" na listagem de pessoas do formulário de inscrição
- Corrige a exibição do nome do agente coletivo nos cards da tela Minhas inscrições
- Corrige a chave de internacionalização do texto "Elegível para cotas" no componente de listagem de inscrições
- Evita erro ao hidratar campos de data inválidos em entidades
- Corrige a importação de formulários de inscrição para preservar os formatos aceitos configurados nos campos de anexo
- Corrige erro ao reordenar etapas na configuração do formulário de oportunidades
- Corrige a exportação de oportunidades para não incluir datas das fases de avaliação quando a opção de exportar datas das fases estiver desmarcada
- Corrige o cálculo ponderado dos subtotais na tela de avaliação técnica
- Corrige os templates de e-mail da fase de recurso
- Corrige a exibição das opções de campos de seleção no formato radio para organizá-las verticalmente na ficha de inscrição
- Corrige a ordenação das últimas planilhas exportadas para exibir os arquivos mais recentes primeiro
- Corrige o uso de modelos de oportunidades para respeitar a visibilidade pública, validar permissões, preservar referências de campos condicionais, evitar fase extra e tratar revisões anteriores ausentes
- Corrige erro 500 na lista de inscrições causado por fases de prestação de informações no cálculo de fase anterior
- Corrige erro na listagem de inscrições de fases sem avaliação configurada
- Corrige validação de datas entre fases para respeitar uma sequência lógica
- Corrige erro ao excluir configuração de avaliação que impedia excluir fases corretamente
- Corrige personalização de cores no Theme Customizer quando o subsite ainda não tinha cores salvas
- Corrige upload de arquivos xlsx no grupo de downloads das entidades
- Reforça a validação de tipos de arquivo permitidos no upload
- Corrige redirecionamento indevido para a tela de suporte ao abrir a ficha de uma inscrição
- Melhora o funcionamento de popovers e seleção de entidade ao criar agente dentro da inscrição

### Melhorias não funcionais
- Otimiza a construção das imagens Docker nos workflows de CI, develop e release candidate ao reutilizar o cache do Buildx armazenado no GitHub Actions
- Permite configurar o cabeçalho HTTP usado para identificar o IP do visitante em ambientes com proxy (ex.: Cloudflare), via variável `PROXY_HEADER`
- Evita que a subida do ambiente falhe quando a tabela de papéis do sistema ainda não existe no banco
- Adiciona atualizações automáticas de banco para normalizar bônus de pontuação antigos e preencher números sequenciais de avaliadores em editais existentes

## [7.7.64] - 2026-07-02
### Melhorias
- Restringe a exclusão de critérios e seções de avaliação técnica e de qualificação documental: somente administradores podem excluir quando já existem avaliações iniciadas, concluídas ou enviadas
- Ao excluir critério ou seção, remove automaticamente as notas/respostas correspondentes do legado das avaliações existentes e reconsolida o resultado
- Exibe avisos distintos para administradores e demais usuários na configuração de critérios das avaliações técnica e de qualificação documental
- Desabilita visualmente os botões de exclusão de critérios e seções para usuários sem permissão

## [7.7.63] - 2026-06-24
### Melhorias
- Melhora a performance da listagem de modelos de oportunidades ao evitar consultas repetidas para identificar modelos oficiais.

### Correções
- Corrige a listagem de avaliações para exibir fases de recurso na tela Minhas avaliações
- Corrige importação de formulários via TXT para que não deixa de importar os filtros por categoria, tipo de proponente e faixa nos campos

## [7.7.62] - 2026-06-19
### Correções
- Corrige os builders das avaliações técnicas e da qualificação documental para que aceitem os dados completos de configuração dos critérios

## [7.7.61] - 2026-06-19
### Melhorias
- Implementa flag que desliga por padrão o envio de e-mails do recurso
- Melhora configuração de cretérios das avaliações técnica e qualificação documental, para que nao fique validando e dando erros a cada clique

## [7.7.60] - 2026-06-18
### Correções
- Corrige a exibição das opções de campos de seleção no formato radio para organizá-las verticalmente na ficha de inscrição
- Corrige erro na criação de critérios na avaliação de qualificação documental

## [7.7.59] - 2026-06-17
### Melhorias
- Implementa uma configuração na fase de recurso que permite habilitar ou desabilitar o sincronismo automático das inscrições quando o recurso é deferido

## [7.7.58] - 2026-06-16
### Correções
- Evita que os ponteiros nextPhaseRegistrationId e previousPhaseRegistrationId fiquem vazios durante o sincronismo da fase de recurso

## [7.7.57] - 2026-06-16
### Correções
- Corrige a propagação de inscrições entre fases, garantindo que apenas inscrições devidamente selecionadas avancem para as fases posteriores
- Corrige CSS da exibição dos ícones de ações (editar, excluir e copiar) na configuração dos campos do formulário

## [7.7.56] - 2026-06-15
### Correções
- Implementa a correção na distribuição dos avaliadores de forma a evitar que uma avaliação já realizada seja desatribuída de um determinado avaliador

## [7.7.55] - 2026-06-12
### Melhorias
- Valida integridade entre seções e critérios de avaliação no backend, impedindo salvamento de critérios órfãos ou com campos obrigatórios vazios
- Exibe mensagens de erro do backend ao salvar configuração de avaliação por qualificação
- Adiciona testes automatizados para validação de configuração de avaliação

### Correções
- Faz ajustes em nomes de colunas na tabela e planilha de avaliações
- Corrige erro ao carregar políticas afirmativas sem pontuação configurada
- Desativa log de tempo de execução durante testes para reduzir ruído no output
- Ajusta layout da configuração de exclusão de contas em Gestão de usuários

## [7.7.54] - 2026-06-10
### Correções
- Corrige exibição dos modelos criados para o saasAdmin
- Corrige inclusão e exclusão de avaliadores na comissão de avaliação sem precisar recarregar a página
- Protege o id da entidade em cache quando a API retorna erro no findOne e ao atualizar permissões das fases

## [7.7.53] - 2026-06-09
### Melhorias
- Implementa fluxo LGPD de solicitação de exclusão de conta em Conta e Privacidade, com modais de confirmação, envio de e-mail ao responsável configurável (ou aos administradores do subsite / todos os usuários com papel administrativo quando não houver e-mail definido) e cópia opcional para o usuário
- Adiciona configuração do e-mail destinatário em Gestão de usuários (global via PUBLIC_FILES ou por subsite)
- Desativa exclusão direta de conta do módulo DeleteAccount em favor do fluxo de solicitação
- Evita o carregamento indesejado de texto e botão ao utilizar o mc-modal

### Correções
- Melhorar controle de permissões para exclusão de fases
- Corrigir validação de campos de inscrição configurados incorretamente
- Corrige o sincronismo das inscrições na fase de recurso, garantindo que avancem normalmente entre as fases

## [7.7.52] - 2026-06-05
### Correções
- Corrige exibição do botão 'Ver mais' para aparecer apenas no mobile

## [7.7.51] - 2026-06-03
### Correções
- Corrige distribuição de avaliadores para respeitar quotas por comissão independentemente, sem balanceamento global entre comissões
- Impede salvamento de valores negativos no campo "Limitar número de avaliadores por inscrição" com validação no frontend e backend
- Corrige o breadcrumb da página de detalhes (single) de oportunidades
- Ajusta exibição do campo @ agente coletivo na configuração de formulário apenas quando a vinculação estiver ativa
- Ajusta importação de campos para importar apenas campos em fases secundárias sem categorias/faixas/tipos

## [7.7.50] - 2026-06-01
### Correções
- Ajusta criação de categorias para impossibilitar salvamento de espaço
- Ajusta exibição do resultado da fase na tela de acompanhamento quando o status é pendente

## [7.7.49] - 2026-05-29
### Melhorias
- Aplicação de função `text` no titulo da página de Termos e Condições

## [7.7.48] - 2026-05-29
### Correções
- Ajusta layout do mobile da listagem de oportunidades
- Adiciona o botão "Ver mais" e limita a descrição dos cards das entidades a no máximo 3 linhas no mobile.

## [7.7.47] - 2026-05-28
### Correções
- garante que uma fase de recurso não seja criada de forma incompleta, faltando metadados ou informações que a definam corretamente como uma fase de recurso
- Implementa mecanismo para encerrar editais de fluxo contínuos, sendo possível definir uma data de término
- Ajustar a coluna Elegível na tabela de inscritos para que exiba 'Sim' ou 'Não' ao invés de um valor booleano
- Faz ajuste para que o valor do eligible seja retornado corretamente no endpoint findRegistration
- Faz ajuste no carregamento de quotas para que o carregamento ocorra de forma performática.

## [7.7.46] - 2026-05-26
### Correções
- Oculta aba 'Eventos' em espaços sem eventos cadastrados

### Melhorias
- Adiciona a opção 'Inscrições' no tipo de contato

## [7.7.45] - 2026-05-26
### Correções
- Ajuste estrutura de Quotas para evitar estouro de memoria

## [7.7.44] - 2026-05-25
### Correções
- Evita estouro de memória ao listar inscrições em editais com várias fases
- Melhora performance do cálculo e exibição de cotas

## [7.7.43] - 2026-05-21
### Correções
- Remove mensagens repetitivas nos logs do servidor sobre prioridade dos processos de atualização de permissões
- Ao abrir uma ficha de avaliação, o sistema deixa de colocar o edital inteiro na fila de atualização de permissões em segundo plano
- A página de avaliação abre bem mais rápido: o plano de trabalho só é carregado nas fases de prestação de contas que realmente usam esse formulário
- Reduz a quantidade de informações enviadas ao navegador ao exibir as etapas do formulário de inscrição
- Evita reprocessar os mesmos campos do formulário de inscrição várias vezes ao montar a página

## [7.7.42] - 2026-05-20
### Correções
- Melhora performace do sistema de criaçao de cache de permissão

## [7.7.41] - 2026-05-19
### Correções
- Corrige erro que impedia o botão exibir detalhamento de aparecer na tela do avaliador do recurso

## [7.7.40] - 2026-05-15
- ### Correçoes
- Corrige erro de estouro de memória durante a ordenaçao por cota
- Corrige erro que impedia a sincronização de inscriçoes entre fases

## [7.7.39] - 2026-05-15
### Correções
- Ajusta exibiçao do nome e id do avaliador nas fases de recurso e normais no exbir detalhamento

## [7.7.38] - 2026-05-14
### Correções
- Corrige erro que impedia a ordenaçao por cotas funcionar corretamente

### Melhorias
- Permite que o avaliador do recurso visualize o detalhamento da avaliação anterior diretamente na tela de avaliação do recurso

## [7.7.37] - 2026-05-14
### Correções
- Remove style inline na single da registration

## [7.7.36] - 2026-05-08
### Correções
- Corrige exibiçao das abas com permissão na aba minhas inscrições e no gerênciamento de usuários

## [7.7.35] - 2026-05-08
### Correções
- Implementa paginaçao no na área de minhas inscriçoes

## [7.7.34] - 2026-05-08
### Melhorias
- Permite configurar a quantidade de itens exibidos por página nas abas de entidades, como agentes, espaços e projetos.
- Adiciona nova aba "Com permissão" na tela de minhas inscrições, para visualizar inscrições onde você tem permissão de gestão.
- Exibe apenas as inscrições do próprio usuário na tela "Minhas inscrições", evitando confusão com inscrições de outros.
- Melhora a gestão de entidades dos usuários ao incluir a aba "Concedido" e ajustar a quantidade de itens exibidos por página.
- Faz organizaçao no CHANGELOG.md

## [7.7.33] - 2026-05-06
### Correções
- Corrige getters de fases para ignorar fases deletadas (status > -10) em previousPhase, previousPhases, nextPhase, nextPhases e lastPhase
- Corrige condição de corrida em EntityTaxonomies::addTerm ao criar termos de taxonomia simultaneamente
- Corrige erro de optional chaining em affirmative-policies--quota-configuration

### Testes
- Adiciona teste de deleção de fase intermediária em oportunidades
- Corrige testes flaky em EvaluationsDistributionTest, OpportunityExporterTest e EvaluationMethodTechnicalTest

## [7.7.32] - 2026-05-04
### Correções
- Possibilita que, no importador de oportunidades, o usuário possa escolher entre importar a oportunidade já publicada ou em rascunho.

## [7.7.31] - 2026-04-28
### Correções
- Corrige salvamento de avaliadores da inscrição por administradores da oportunidade

## [7.7.30] - 2026-04-28
### Correções
- Corrije erro que redireciona o usuário admin sempre para a tela de suporte ao acessar a single de inscriçao
- Corrige erro que quebra o recurso devido à falta de datas configuradas nas fases avaliativas
- Corrige o carregamento dos detalhes do recurso quando o step vertical está fechado.

## [7.7.29] - 2026-04-22
### Correções
- Corrige erro no upload de arquivos xlsx no grupo de downloads das entidades

## [7.7.28] - 2026-04-20
### Melhorias
- Melhora validação de tipos de arquivo, impedindo que sejam feitos uploads de arquivos potencialmente perigosos

## [7.7.27] - 2026-04-16
### Correções
- Corrige erro que impedia enviar a inscrição devido a ero na data de nascimento
- Corrige carregamento do componente request-agent-avatar

## [7.7.26] - 2026-04-14
### Correções
- Corrige importação de oportunidades para evitar referência curcular

## [7.7.25] - 2026-04-13
### Correções
- Corrige deleção indevida de roles, agents e procurations ao salvar entidades. Os mapeamentos ManyToOne de Agent, Role e Procuration não declaravam inversedBy, impedindo o Doctrine de sincronizar as coleções OneToMany do User, o que causava orphanRemoval durante computeChangeSets() no flush
- Corrige detached entity ao deletar Job após execução em lotes
- Corrige incompatibilidade de assinatura em EvaluationSimpleBuilder::setStatus

### Refatoração
- Remove orphanRemoval=true de todos os mapeamentos OneToMany. Deletes são controlados pelo método delete() das entidades, e cascade={"remove"} + onDelete="CASCADE" garantem a deleção em cascata

## [7.7.24] - 2026-04-13
### Correções
- Corrige erros durante a execução das migraçoes mc-updates e db-updates

## [7.7.23] - 2026-04-12
- Corrige deleção indevida de roles, agents e procurations ao salvar entidades. Os mapeamentos ManyToOne de Agent, Role e Procuration não declaravam inversedBy, impedindo o Doctrine de sincronizar as coleções OneToMany do User, o que causava orphanRemoval durante computeChangeSets() no flush

## [7.7.22] - 2026-04-07
### Correções
- Faz correção na criação e utilização de modelos que ocasionavam erros na criação das etapas do formulário de inscrição

## [7.7.21] - 2026-04-02
### Correções
- Corrige um erro que impedia a exibição do formulário de avaliação contínua do recurso

## [7.7.20] - 2026-03-30
### Melhorias
- Implementa visualização das datas de recurso no step vertical de fases

## [7.7.19] - 2026-03-27
### Correções
- Faz ajuste para que os campos do tipo Moeda sejam validados corretamente corretamente quando obrigatorios
- Corrige um erro ao excluir a configuração de avaliação, garantindo que a exclusão das fases continue funcionando corretamente sem falhas

## [7.7.18] - 2026-03-20
### Melhorias
- Implementa novo botão na ação da tabela de avaliações para poder excluir um avaliador da inscrição
- Melhora a configuração de inclusão e exclusão de avaliadores na inscrição (checkboxes), para que tenha efeito imediato, sem a necessidade de redistribuição

### Correções
- Corrige erro no duplicador de oportunidade que impede a cópia correta dos arquivos
- Corrige um erro ao excluir a configuração de avaliação, garantindo que a exclusão das fases continue funcionando corretamente sem falhas

## [7.7.17] - 2026-03-19
### Correções
- Corrige exibição do indicador de campo obrigatório (*obrigatório) no label do campo de listagem de endereços quando configurado como obrigatório pelo gestor.
- Corrige exibição do indicador de campo obrigatório (*obrigatório) no label do campo de listagem de pessoas quando configurado como obrigatório pelo gestor.
- Corrige expressão Angular inválida no `ng-if` do campo de deficiências na listagem de pessoas da ficha de inscrição
- Corrige salvamento do campo de deficiências na listagem de pessoas da ficha de inscrição
- Corrige erro que impedia a distribuição de avaliações em inscrições de fases intermediárias

## [7.7.16] - 2026-03-11
### Melhorias
- Implementação de novo campo de tabela para ser usado nos formulários de inscrições
- Atualiza pacotes pnpm
- Implementa testes para a aplicação de resultados das avaliações

## [7.7.15] - 2026-03-10
### Correções
- Aplica verificação para evitar a criação de sessões sem critérios de avaliação no método de avaliação técnica.
- Ajusta a exibição da aba de avaliação na oportunidade para o avaliador do edital.
- Corrige erro ao formatar a data no método _logMailMessage()

### Melhorias
- Inclui nova área de atuação "Cultura do Povo Tupiniquin"
- Melhorias na documentação PHP DOC do sistema

## [7.7.14] - 2026-03-06
### Correções
- Corrige endpoint createAppealPhaseRegistration para verificar se já existe inscrição do proponente na fase de recurso
- Ajusta a exibição dos avaliadores da fase de recurso na página individual da inscrição, permitindo selecionar a lista de inclusão e exclusão de avaliadores das fases avaliativas do recurso.
- Implementa mc-update para fazer a normalização dos campos de CPF e CNPJ do registration_meta
- Remove método que removia máscaras de CPF e CNPJ no momento do envio da inscrições
- Implementa comportamento correto de fluxo contínuo com data final: inicializa publishTimestamp da última fase, inicializa datas da fase de avaliação e propaga automaticamente alterações do publishTimestamp para as fases de avaliação vinculadas

## [7.7.13] - 2026-03-06
### Melhorias
- Adiciona filtro de selos na tela de busca de eventos, ativável via variável de ambiente `EVENTS_FILTER_SEALS`
- Adiciona filtro de estado e cidade na tela de busca de eventos, ativável via variável de ambiente `EVENTS_FILTER_STATES_AND_CITIES`

### Correções
- Ajusta filtro de arquivo na api para possibitar valores vazios

## [7.7.12] - 2026-03-04
### Correções
- Faz ajuste no campo dataDeNascimento para que o formato de data seja interpretado corretamente.
- Corrige exibição de campos na fase de recurso nas opções da configuração filtro de inscrição para avaliadores/comissão
- Corrige endpoint createAppealPhaseRegistration para verificar se já existe inscrição do proponente na fase de recurso

## [7.7.11] - 2026-03-03
### Melhorias
- Refatora o componente de Configuração filtro de inscrição para avaliadores/comissão
- Adiciona opções de campos de seleção múltipla e checkbox no novo componente de configuração de filtro

### Correções
- Realiza a correção para o carregamento adequado das geodivisões do responsável na tabela e na planilha de inscritos.
- Ajusta regra para permitir publicação de resultado da fase para antes, durante ou depois da data final da fase

## [7.7.10] - 2026-03-02
### Correções
- Corrige erro de verificação de inscrições abertas no card de listagem de oportunidades

## [7.7.9] - 2026-02-26
### Melhorias
- Adiciona possibilidade de filtro por arquivo na api

## [7.7.8] - 2026-02-25
### Correções
- Corrige a remoção de avaliações quando um avaliador é excluído de uma comissão, afetando apenas a comissão correta.

## [7.7.7] - 2026-02-24
### Correções
- Corrige a aplicação de resultados da avaliações por pontuação e classificação
- Corrige a exibição do valor da coluna "Bônus por pontuação aplicadas a inscrição" na tabela de inscrições

## [7.7.6] - 2026-02-22
### Correções
- Corrige permissão para administrador da oportunidade remover uma avaliação
- Corrige os campos visíveis para o avaliador para nao ignorar campos com somente uma fase de coleta de dados

## [7.7.5] - 2026-02-13
### Correções
- Corrige falha que impedia o carregamento correto de alguns avaliadores na tela das listas de inclusão e exclusão.

## [7.7.4] - 2026-02-10
### Melhorias 
- Implementa uma flag no componente opportunity-evaluation-committee que permite indicar que os dados devem ser salvos no agente relacionado
- Implementa getters e setters para persistir os filtros individuais dos avaliadores no agente relacionado
- Ajusta a lógica de distribuição das avaliações para considerar os filtros definidos no agente relacionado
- Implementa endpoints para configurar os filtros individuais dos avaliadores, cada um em seu respectivo agente relaciona

## [7.7.3] - 2026-02-02
### Correções
- Corrige erro que impedia enviar a inscrição

### Melhorias
- Implementa teste para garantir o correto funcionamento do envio da inscrição

## [7.7.2] - 2026-01-28
### Correções
- Correção no salvamento de metadados

## [7.7.1] - 2026-01-26
### Correções
- Corrige exibição de anexos no PDF de inscrição, respeitando a ordem dos campos (displayOrder) e exibindo marcadores de campos obrigatórios

## [7.7.0] - 2025-12-19
### Novas Funcionalidades
- Exportador / Importador de oportunidades
- Lista de entidades seladas na single dos selos
- Opção para habilitar página de certificado na configuração de selo
- Aba de eventos na single de espaços com listagem de eventos programados no local
- Aba de eventos na single de projetos com listagem de eventos vinculados e suas ocorrências
- Fediverso como rede social nos metadados das entidades
- Adiciona restrição de tipos de arquivo permitidos em campos anexo do formulário
- Oportunidade apenas para divulgação - permite criar oportunidades informativas onde as inscrições não são feitas pela plataforma
- Exportação de ficha de inscrição em PDF com mesclagem automática de anexos PDF em um único arquivo

### Melhorias nas avaliação
- Possibilidade de configuração de limite de inscrições para os avaliadores
- Botão de excluir avaliação para os gestores da oportunidade
- Mantém a avaliação como pendente enquanto não houver modificação, evitando que o simples acesso à página de avaliação marque a avaliação como iniciada
- Novo filtro para comissão por data de envio da inscrição, possibilitando comissões que avaliem somente as inscrições enviadas em determinado período
- Possibilidade de configurar uma lista de inscrições para os avaliadores das comissões
- Substituição de avaliadores, passando todas as incrições que ainda não foram concluídas (pendentes e iniciadas) para um novo avaliador, sem redistribuir as avaliações

### Melhorias
- Redireciona usuario para o perfil quando o mesmo esta em rascunho ou com dados obrigatórios não preechidos
- Adiciona suporte a autenticação JWT nas requisições para API [(1)](#770-snp)
- Melhoria na exibição das mensagens de erro para capturar e exibir mensagens específicas
- Melhora a comunicação da interface para deixar claro que a alteração de critérios ou sessões só deve ser feita por administradores quando já existirem avaliações técnicas enviadas.
- Remove espaços múltiplos e espaços no início/fim do nome e nome completo das entidades
- Adiciona campos de Galeria de Fotos, Vídeos e Downloads como opções de campos do agente responsável em formulários de inscrição, permitindo que o gestor solicite portfólio visual, galeria de vídeos ou documentos anexos que sincronizam automaticamente com o perfil do agente [(2)](#770-funarte)
- Download em lote de anexos da inscrição em formato ZIP
- Habilita as revisões para usuários, fases de avaliação, selos e funções de usuário

### Correções
- Corrige warnigs no navegador devido a problemas com o componente entity-field
- Implementa verificações para evitar warnings indesejados referente ao componente de localização
- Ajusta ApiQuery para evitar que _addFilterByMetadata crie JOIN's duplicados
- Corrige função replaces da classe i
- Corrige nome do hook entity().archive:after
- Corrige busca pela chave primária da tabela Job
- Impede que o usuarios que não são admnistradores alterem critérios ou sessões de critérios de avaliação técnica se já existem avaliações enviadas
- Corrige erro ao salvar e publicar a entidade, que interpretava mensagens de erro de forma incorreta

### Melhorias não funcionais
- LifecycleCallbacks na Entities\SealRelation
- Função \query que faz uma consulta no banco e imprime o resultado como uma tabela ascii
- Impede a inserção do mesmo selo mais de uma vez em uma entidade
- Possibilita a escrita de mc-updates para entidades fora do namespace MapasCulturais\Entities
- Implementa novos hooks na edit de espaço e no componente entity-field
- Infraestrutura para testes: novos builders, traits e directors

### Créditos
<a name="770-snp"></a>
1. <small>Melhoria desenvolvida pelo Ministério das Cidades, através da Secretaria Nacional de Periferias, para o Prêmio Periferia Viva</small>
<a name="770-funarte"></a>
2. <small>Melhoria desenvolvida pela Funarte (Fundação Nacional de Artes) para a Rede das Artes</small>

## [7.7.67] - 2026-05-06
### Correções
- Faz implementaçao para que a ficha de inscriçao do recurso tambems eja exibida na single

##[7.6.66] - 2026-04-28
### Correções
- Garante que campos de anexo permaneçam desabilitados no formulário quando o agente de suporte possui permissão somente de leitura

##[7.6.65] - 2026-04-28
### Correções
- Corrige erro que permitia aos agentes de suporte editarem campos, mesmo com permissões apenas de visualização

##[7.6.64] - 2026-04-22
### Correções
- Corrige erro no upload de arquivos xlsx no grupo de downloads das entidades

## [7.6.63] - 2026-04-20
## Melhorias
- Melhora validação de tipos de arquivo, impedindo que sejam feitos uploads de arquivos potencialmente perigosos

## [7.6.62] - 2026-03-25
### Correções
- Faz ajuste para que os campos do tipo Moeda sejam validados corretamente corretamente quando obrigatorios

## [7.6.61] - 2026-03-19
### Correção
- Corrige erro que impedia a distribuição de avaliações em inscrições de fases intermediárias.

## [7.6.60] - 2026-03-17
### Melhorias
- Importação de campos do formulário agora é feita em segundo plano e um e-mail é enviado ao término informando o status da operação

### Correções
- Corrige erro que impedia a listagem de inscrições em rascunho no painel "Minhas inscrições" quando o período de inscrição do edital estava encerrado

## [7.6.59] - 2026-03-16
### Melhorias
- Atualiza pacotes pnpm

## [7.6.58] - 2026-03-13
### Melhorias
- Aplica melhoria para que possamos forçar o save em métodos PUT via header

### Correções
- Corrije erro no componente entity-field

## [7.6.57] - 2026-03-10
### Correções
- Aplica verificação para evitar a criação de sessões sem critérios de avaliação no método de avaliação técnica.
- Ajusta a exibição da aba de avaliação na oportunidade para o avaliador do edital.

### Melhorias
- Inclui nova área de atuação "Cultura do Povo Tupiniquin"

## [7.6.56] - 2026-03-06
### Correções
- Corrige endpoint createAppealPhaseRegistration para verificar se já existe inscrição do proponente na fase de recurso
- Ajusta a exibição dos avaliadores da fase de recurso na página individual da inscrição, permitindo selecionar a lista de inclusão e exclusão de avaliadores das fases avaliativas do recurso.
- Implementa mc-update para fazer a normalização dos campos de CPF e CNPJ do registration_meta
- Remove médodo que removia mascaras de cpf e cnpj no momento do envio da inscrições

## [7.6.55] - 2026-03-04
### Correções
- Faz ajuste no campo dataDeNascimento para que o formato de data seja interpretado corretamente

## [7.6.54] - 2026-03-03
### Correções
- Ajusta regra para permitir publicação de resultado da fase para antes, durante ou depois da data final da fase.

## [7.6.53] - 2026-03-02
### Correções
- Corrige erro de verificação de inscrições abertas no card de listagem de oportunidades

## [7.6.52] - 2026-02-27
### Melhorias
- Aplica melhoria no campo @ de endereço para possibilitar que se defina quais subcampos do endereço sejam obrigatórios no formulário de inscrição

## [7.6.51] - 2026-02-26
### Melhorias
- Adiciona possibilidade de filtro por arquivo na api

## [7.6.50] - 2026-02-25
### Correções
- Corrige a remoção de avaliações quando um avaliador é excluído de uma comissão, afetando apenas a comissão correta.

## [7.6.49] - 2026-02-24
### Correções
- Corrige a aplicação de resultados da avaliações por pontuação e classificação
- Corrige a exibição do valor da coluna "Bônus por pontuação aplicadas a inscrição" na tabela de inscrições

## [7.6.48] - 2026-02-23
### Correções
- Corrige exibição de indicação do campo obrigatório de país

## [7.6.47] - 2026-02-22
### Correções
- Corrige os campos visíveis para o avaçliador para nao ignorar campos com sosmente uam fase de coleta de dados

## [7.6.46] - 2026-02-19
### Melhorias
- Aplica melhorias no processo de envio de denúncia e contato, permitindo definir uma lista configurável de destinatários para o envio de e-mails

## [7.6.45] - 2026-02-12
### Correções
- Corrige falha que impedia o carregamento correto de alguns avaliadores na tela das listas de inclusão e exclusão.

## [7.6.44] - 2026-02-11
### Melhorias
- Melhora desempenho do mc-update de noralização da coluna valuers_exceptions_list 

## [7.6.43] - 2026-02-11
### Correção
- Implementa mc-update para normalizar a coluna valuers_exceptions_list das inscrições

## [7.6.42] - 2026-02-09
### Correções
- Corrige exibição do botão de "Editar informações enviadas" na tela de acompanhamento

## Melhorias
- Adiciona novo hook no componente de configuração de edição de inscrição

## [7.6.41] - 2026-02-06
### Correções
- Implementação de verificações para campos editáveis da inscrição

## Melhorias
- Adiciona novo hook no componente de suporte

## [7.6.40] - 2026-02-04
### Correções
- Exibe indicador de campo obrigatório no campo País do formulário de endereço
- Corrige preenchimento do campo de país internacional na edição de agente

## [7.6.39] - 2026-01-29
### Correções
- Implementa pase exclusivo para o Spotify que identifique todas as variações de URL's disponíveis

## [7.6.38] - 2026-01-27
### Melhorias
- Adiciona descrição de imagem nos banners da home

## [7.6.37] - 2026-01-27
### Correções
- Corrige erro na persistência dos termos de usop no banco de dados

## [7.6.36] - 2026-01-23
### Correção
- Corrige warnings no carregamento do componente opportunity-appeal-phase-config
- Ajusta getter Opportunity.phases para que devolva os objetos da fase de recurso corretamente

## [7.6.35] - 2026-01-22
### Melhorias
- Separa os banners da home em template parts, facilitando o gerenciamento e a manipulação dos banners via hooks

## [7.6.34] - 2026-01-19
### Correção
- Corrige erro que impedia o uso do plano de metas

## [7.6.33] - 2026-01-16
### Correções
- Corrige bug visual na remoção de administradores de entidades, onde ao excluir um administrador era removido visualmente outro da lista

## [7.6.32] - 2026-01-15
### Correções 
- Ajusta para que seja possivel solicitar recurso em todos os status de inscrição na fase de recurso

## [7.6.31] - 2026-01-09
### Correções
- Ajusta o redirecionamento para usuários com perfil incompleto ou com erro, aplicando o magicGetter na validação dos erros do agente
- Corrige a busca de dados no método getDataFromApi() do componente mc-entity, que falhava quando havia o parâmetro @keywords

## [7.6.30] - 2026-01-06
### Melhorias
- Implementa forma de exibir todas as taxonomias obrigatórias no modal de criação de agente

## [7.6.29] - 2026-01-05
### Correções
- Corrige copia de áreas de interesse ao criar um modelo de oportunidade

## [7.6.28] - 2025-12-26
### Correções
- Corrige filtro de usuários na gestão de usuários

## [7.6.27] - 2025-12-19
### Correções
- Corrige exibição do campo de endereço no formulário de inscrição
- Corrige salvamento do CEP no campo de endereço no formulário de inscrição

## [7.6.26] - 2025-12-10
### Correções
- Corrige permissão de edição de campos bloqueados no formulário de inscrição
- Adiciona todos os campos da lista de pessoas na ficha de inscrição e na exportação da lista de inscrição
- Corrige seleção de campos na API
- Remove codigo que insere o sergmento cultural da tabela de agentes
- Ajusta verificação de permissões para permitir que gestores da oportunidade visualizem todos os campos do formulário de inscrição, mesmo sem serem administradores do sistema
- Corrige erro que impedia a exibição do botão de editar campos do formulário quando liberado período de edição para o usuário

## [7.6.25] - 2025-11-27
### Melhorias
- Implementa validação dos campos no momento do salvamento de entidades 
- Melhoria na legenda da galeria de imagens

### Correções
- Correção nos testes

## [7.6.24] - 2025-11-14
### Melhorias
- Redireciona usuario para o perfil quando o mesmo esta em rascunho ou com dados obrigatórios não preechidos
- Implementa novos hooks na edit de espaço e no componente entity-field

### Correções
- Corrige warnigs no navegador devido a problemas com o componente entity-field
- Implementa verificações para evitar warnings indesejados referente ao componente de localização
- Ajusta ApiQuery para evitar que _addFilterByMetadata crie JOIN's duplicados
- Corrige função replaces da classe i
- Corrige label do campo nome do modal
- Ajusta a verificação de exibição do tipo no modal de criação de agente, garantindo o funcionamento correto mesmo quando houver replacements

## [7.6.23] - 2025-10-31
### Melhorias e correções não funcionais
- Implementa novos hooks na edit dos agentes

### Correções
- Corrige erro que ocorria ao ordenar resultados com campos string vazios convertidos para FLOAT no ApiQuery

## [7.6.22] - 2025-10-28
### Correções
- Corrige criação de avaliação na rota de nova avaliação

### Melhorias e correções não funcionais
- Corrige permissão na propagação do score e do eligible entre as fases da inscrição
- Reformações de código para melhorar a leitura

## [7.6.21] - 2025-10-24
### Correções
- Corrige listagem de avaliações da fase de recurso


## [7.6.20] - 2025-10-22
### Correções
- Corrige filtro de ordenamento na lista de avaliações "mais recentes primeiro" e "mais antigas primeiro" pela ordem de envio da inscrição
- Corrige criação de avaliação quando não é informado o user na url da requisição, criando para o usuário autenticado

### Melhorias
- Template part para os créditos do footer

## [7.6.19] - 2025-10-20
### Correções
- Corrige salvamento de avaliação do método de avaliação qualificação documental
- Corrige salvamento de avaliação por usuários admins

## [7.6.18] - 2025-10-16
### Correções
- Corrige remoção de fase de avaliação quando a próxima fase for a última fase e a fase atual não for uma fase de coleta de dados

## [7.6.17] - 2025-10-16
### Correções
- Corrige verificação do header que força o salvamento das requisições PATCH que contenham erro de validação

## [7.6.16] - 2025-10-15
### Correções
- Corrige funcionamento dos campos somente leitura do módulo de suporte

## [7.6.15] - 2025-10-15
### Melhorias
- Ajuste na visualização dos status das avaliações do avaliador para que seja exibido sempre que houver avaliações, mesmo que não tenham filtros configurados
- Ajuste na distribuição para que distribua também as inscrições já avaliadas quando houver configurações na lista de inclusão de avaliadores.

## [7.6.13] - 2025-10-14
### Correções
- Ajuste da exibição de acessibilidade na lista de espaços
- Ajustes de filtros de categoria, faixa e tipo de proponente no suporte
- Ajuste da visibilidade dos campos do formulário de inscrição condicionado a pergunta "Vai concorrer por cotas"?
- Corrige a consolidação de resultado da avaliação do tipo habilitação documental
- Corrige exibição da data da inscrição na tela de avaliação
- Corrige criação de espaço
- Evita quebra no getSummary da fase de avaliação

### Melhorias não funcionais
-- Novos hooks para manipulação na página de edição dos espaços

## [7.6.12] - 2025-10-08
### Correções
- Ajuste a estilização do campo pessoa com deficiência
- Padroniza labels dos campos da página de edição de agente individual
- Ajuste de estilização na tela de aceitação de termos de uso e política de privacidade
- Corrige destinatário dos emails de início de inscrições quando o agente não tem o email privado definido
- Evita que entidades em rascunho e lixeira sejam exportados nas planilhas

### Melhorias
- Adiciona funcionalidade de remoção do supra espaço

### Melhorias não funcionais
- Novo hook para manipulação do título da página
- Novo hook para manipulação do tipo de requisição do salvamento das entidades, que por padrão é PATCH, possibilitando definir para PUT
- Viabiliza, na interface, mensagem de erro para o campo de upload de avatar das entidades

## [7.6.11] - 2025-10-07
### Correções
- Corrige erro na avaliação de qualificação documental, que exigia uma opção para desabilitação mesmo quando não existia opções configuradas
- Corrige erro que impedia o carregamento da inscrição, quando não existia step configurado em algum campo
- Ajusta para que o script de cotas não quebre quando não existe configurações de cotas definidas ou se as configurações  estão incompletas
- Corrige filtros da tabela de agentes individuais
- Corrige funcionalidade de limpar filtros da tabela de agentes
- Corrige exibição das tabelas de agentes e agentes individuais

## [7.6.10] - 2025-10-02
### Correções
- Corrige conflito entre a criação de inscrição e a pré visualização de formulários
- Faz ajustes para evitar que fique arquivos duplicados na inscrição
- Corrige db-update que ajusta o metadado pessoa com deficiência

### Melhorias
- Implementa botão de alteração de senha para ser usados em providers externos Ex.: Authentik
- Implementa método que melhora a auto aplicação de resultados das avaliações melhorando a usabilidade da funcionalidade

## [7.6.9] - 2025-09-26
- Corrige criação de oportunidade de fluxo contínuo
- Corrige permissão de bloquear uma entidade para edição quando a permissão de modificar foi dada por um role
- Evita que campos @ condicionados tentem apagar a informação da entidade relacionada
- Corrige salvamento de formulário de edição de campos de inscrição 

## [7.6.8] - 2025-09-25
### Correções
- Corrige exibição do link da inscrição na exportação da planilhas de inscritos
- Corrige exibição dos campos do tipo "Lista de Pessoas" na exportação da planilha de inscritos
- Corrige erro que exibia campos indevidos para o admnistrador na ficha de inscrição
- Corrige exibição do link da inscrição na tabela e planilha de inscritos
- Corrige ordenação dos campos do formulário de avaliação
- Corrige layout da tela de acompanhamento de inscrição no mobile
- Corrige salvamento de formulário de edição de campos de inscrição quando há campos @ condicionados

## [7.6.7] - 2025-09-19
### Correções
- Implementa db-updates para ajustar as avaliações, garantindo compatibilidade com a nova estrutura de comissões de avaliação

## [7.6.6] - 2025-09-17
### Correções
- Corrige condição de exibição do botão de recurso para não aparecer quando o período de recurso não estiver aberto
- Corrige a exibição dos campos condicionais do formulário, exibindo-os corretamente quando existe condicionalidade por tipo de proponente
- Corrige exibição da pre visualização do formulário de inscrição
- Corrige links para arquivo compactado dos anexos dos formulários de inscrição

### Melhorias
- Exibe hora de abertura e fechamento da fase de recurso nas sanfonas de configuração de fases

### Outros
- Script de limpeza dos arquivos compactados com os anexos dos formulários. Para executar o script é necesário definir a variável de ambiente `CLEAN_ZIPARCHIVE=1`
- Mudança no entrypoint do Docker, fazendo os comandos de mudança de permissão das pastas não serem recursivos, diminuindo o tempo para subir o ambiente

## [7.6.5] - 2025-09-16
### Corrções
- Corrige o endpoint ALL_error para capturar corretamente as exceções
- Corrige erro no método EvaluationMethodContinuous que impedia o avaliador de encerrar o CHAT
- Corrige a sintaxe HTML do componente de exibição dos detalhes da avaliação documental
- Oculta o checkbox que ativa ou desativa a exibição de parecer na avaliação contínua
- Corrige a exibição do botão de detalhamento na tela de acompanhamento da inscrição
- Corrige a aplicação dos resultados da avaliação nos casos de avaliação documental
- Corrige a exibição da data de publicação de resultados nos steps de configuração das fases da oportunidade
- Impede que os pareceres sejam carregados no front-end quando não estiver permitido exibi-los
- Corrige exibição de resultados da inscrição para mostra apenas quando a fase estiver publicada ou, em fases de recurso, tambem se o chat estiver ativo para múltiplas respostas
- Corrige o balanceamento da distribuição de avaliações quando já existem avaliações com status maior que 1 (Iniciadas)
- Corrige execuções de tarefas em segundo plano para evitar quebra caso a(s) entidade(s) vinculada(s) ao job não exista(m) mais

### Melhorias
- Adicionado aviso que explica que, ao ativar o chat, o detalhamento da avaliação também ficará visível mesmo sem publicação da fase
- Implementa o método shouldDisplayEvaluationResults para verificar se uma inscrição está apta ou não a exibir os resultados da avaliação
- Diminui a frequência da verificação do status da distribuição de avaliações no intervalo que nao esta distribuindo

## [7.6.4] - 2025-09-09
### Correções
- Implementa mc-update para normalização das comunidades Tradicionais 
- Corrige o método refreshed das entidades
- Corrige componente entity-activity-card que quebrava pela falta do use da classe de internacionalização
- Corrige layout da página de busca de eventos
- Botão de solicitar recurso em fases avançadas do edital
- Corrige exibição do campo de estados na estrutura de endereço internacional
- Corrige listagem de avaliações da fase de recuros
- Corrige exibição do status na teela de acompanhamento

### Melhorias e correções não funcionais
- Flag para desabilitar a atualização automática do update_timestamp das entidades

## [7.6.3] - 2025-09-04
### Correções
- Corrige distribuição das comissões quando há avaliadores repetidos em comissões diferentes que tenham filtro configurados
- Corrige resumo das avaliações dos avaliadores dentro das comissões, para exibir somente as avaliações da comissão
- Corrige alguns warnings

## [7.6.2] - 2025-08-30
### Correções
- Corrige ordenação por classificação quando não há faixas no edital

## [7.6.1] - 2025-08-29
### Melhorias
- Muda o fetch mode da relação __metada para EAGER
- Aplicação de função `text` em textos do rodapé, permitindo a manipulação e personalização por meio de temas e plugins.
- Tradução para o inglês (wip)
- Verificação da existência de um metadado com a mesma chave antes de salvar o metadado
- Ajustar a label do campo "E-mail pessoal" para "E-mail privado" nos agentes individuais e coletivos.

### Correções
- Impede que a funcionalidade de duplicar oportunidade duplique a commisão de avaliação do edital de origem
- Impede que a funcionalidade de duplicação de oportunidade mantenha os selos relacionados do edital de origem no edital copiado
- Impede que a funcionalidade de duplicação de oportunidade mantenha os agentes relacionados do edital de origem no edital copiado
- Impede que a data de criação permaneca igual ao edital original na funcionalidade de duplicar oportunidade
- Impede que a funcionalidade de duplicação de oportunidade mantenha o mesmo dono do edital de origem no edital copiado

### Correções
- Corrige componente `opportunity-owner-type` que estava quebrada com as novas traduções do ES e EN

## [7.6.0] - 2025-08-20
### Novas Funcionalidades
- Novo **módulo de recursos**[(1)](#hl-funpar) que permite que o gestor configure fases de recurso nos editais/oportunidades, possibilitando que proponentes contestem o resultado de fases específicas. É possível habilitar um formulário personalizado para a solicitação de recurso e definir uma comissão avaliadora responsável por analisar essas solicitações, garantindo mais transparência e formalização no processo dentro da plataforma.
- Módulo **plano de metas**[(2)](#ufpr) que permite ao gestor configurar um formulário, disponível já na fase de inscrição, para que os proponentes descrevam quais metas pretendem alcançar, prazos de execução e as entregas previstas para cada meta, garantindo maior clareza e detalhamento dos objetivos e compromissos dos projetos que estão submetendo.
- **Modelos de oportunidades**[(2)](#ufpr) - Funcionalidade que permite o salvamento de oportunidades já configuradas como modelos que podem ser utilizados para a criação de oportunidades já pré-configuradas.
- **Duplicação de oportunidades**[(2)](#ufpr) - Funcionalidade que permite a criar uma cópia de uma outra oportunidade já inteiramente configurada.
- Módulo de **monitoramento e prestação de contas**[(1)](#hl-funpar) que permite ao gestor configurar fases de envio de informações para acompanhar o andamento das metas e entregas declaradas na inscrição (_plano de metas_) pelos proponentes contemplados. A última dessas fases é a prestação final de informações, ou prestação de contas, de preenchimento obrigatório para todos os contemplados. (1)
- **Documentos oficiais**[(1)](#hl-funpar) - melhoria na interface de bloqueio de campos por selos verificadores de documento, como por exemplo um selo _GOV.br_ que valide os campos _CPF_, _Nome Completo_, _Telefone Privado_, exibindo ao lado do campo o ícone do selo e a data da validação do campo. (1)
- **Editais de fluxo contínuo**[(3)](#hl-scdc), onde as inscrições podem ficar abertas indefinidamente e os proponentes recebem os resultados conforme avançam nas fases (como análise técnica ou avaliação documental), sem depender de datas pré-fixadas para divulgação coletiva do resultado — ideal para programas de fomento contínuo ou ocupação de espaços culturais.
- **Certificação automática de proponentes**[(3)](#hl-scdc) por meio de selos vinculados às fases dos editais, que são atribuídos conforme o proponente avança no processo — por exemplo, ao ser aprovado na análise documental, recebe um selo de "CPF verificado", e ao ser contemplado na fase final, ganha o selo "Fomento 2025".
- **Autoaplicação das avaliações**[(3)](#hl-scdc) - Quando todos os avaliadores de uma inscrição finalizam suas avaliações, o sistema processa automaticamente o resultado das avaliações e atualiza o status da inscrição dispensando qualquer ação manual pela equipe gestora.
- **Formulários de inscrição por etapas**[(3)](#hl-scdc) - agora é possível dividir o formulário de inscrição em etapas, organizando os campos em blocos sequenciais. A tela de inscrição foi redesenhada para essa nova estrutura, tornando o preenchimento mais claro e fluido para os proponentes.
- **Nova interface de configuração das comissões de avaliação**[(3)](#hl-scdc) que permite maior flexibilidade e controle na gestão das comissões de avaliação dos editais.
  - **Múltiplas comissões**: Agora é possível criar diversas comissões em um mesmo edital, cada uma com critérios próprios de distribuição das inscrições.
  - **Filtros no nível da comissão**: Os filtros (antes aplicados individualmente por avaliador) agora podem ser definidos na comissão, usando qualquer campo de seleção do formulário, além de categoria, tipo de proponente e faixa. (Continua possível aplicar subfiltros específicos por avaliador dentro da comissão.)
  - **Limite de avaliadores por inscrição**: Permite definir quantos avaliadores de uma comissão analisarão cada inscrição, facilitando editais com grande volume.
  - **Comissão de voto de minerva**: Nova instância que recebe inscrições com avaliações divergentes para desempate.
  - **Maior transparência no processo de distribuição**: Interface que exibe o progresso da distribuição das inscrições entre os avaliadores, especialmente útil em grandes editais.
- **Configuração avançada de status das inscrições**[(4)](#hl-secultpe) - agora é possível configurar quais status de inscrições estarão ativos em cada fase do edital, além de customizar seus nomes para melhor se adequar a cada organização ou situação. 
- **Internacionalização dos endereços**[(5)](#hl-ibercultura) - para atender os distintos formatos de coleta de endereços existentes. Possibilidade de criação de componentes específicos para cada país.

### Melhorias e correções não funcionais
- Novos tipos de metadados:
  - **object** - serializa / deserializa um json fazendo um cast para (object)
  - **array** - serializa / deserializa um json fazendo um cast para (array)
  - **entity** - possibilita a vinculação de entidade em metadados
- Parâmetro para substituições na função text do javascript;
- Refatoração da distribuição das avaliações para não dependerem mais do cache de permissão;
- Nova estrutura para os testes automatizados 
- Corrige função de tradução para que faça a leitura dos arquivos de tradução dos plugins
- Operador IN para metadados de seleção múltipla

### Créditos
<a name="hl-funpar"></a>
1. <small>Funcionalidade desenvolvida pela hacklab/ por meio do contrato com a FUNPAR, referente à execução do TED Mapas MinC</small>
<a name="ufpr"></a>
2. <small>Funcionalidade desenvolvida pela UFPR, por meio TED Mapas MinC com colaboração da hacklab/</small>
<a name="hl-scdc"></a>
3. <small>Funcionalidade desenvolvida pela hacklab/ por meio de cooperação com a SCDC</small>
<a name="hl-secultpe"></a>
4. <small>Funcionalidade desenvolvida pela hacklab/ por meio do contrato com a SECULT/PE</small>
<a name="hl-ibercultura"></a>
5. <small>Funcionalidade desenvolvida pela hacklab/ por meio do contrato com o programa IberCultura Viva</small>

## [7.5.68] - 2025-10-07
### Correções
- Corrige template de e-mail de aviso de inscrição selecionada para exibir o number da inscrição corretamente

## [7.5.67] - 2025-09-26
### Correções
- Corrige permissão para edição via role criado na página de funções de usuário

## [7.5.66] - 2025-09-05
### Correções
- Corrige paginação de oportunidades

## [7.5.65] - 2025-09-04
### Correções
- Corrige erro que exibia os campos para o avaliador mesmo quando estavam bloqueados após o envio da avaliação.

## [7.5.64] - 2025-08-30
### Correções
- Corrige ordenação por classificação quando não há faixas no edital

## [7.5.63] - 2025-08-29
### Correções
- Corrige erro no componente entity-field-datepicker que impedia deixar vazios os campos de datas não obrigatórias

## [7.5.62] - 2025-08-28
### Correções
- Corrige exibição da lista de últimas planilhas exportadas no componente mc-export-spreadsheet

## [7.5.61] - 2025-08-27
### Correções
- corrige exibição dos pareceres e detalhamentos para o proponente no método de avaliação documental

## [7.5.60] - 2025-08-12
### Correções
- Ajusta para que seja recriado o cache da inscrição quando usuário acessa a mesma

## [7.5.59] - 2025-08-08
### Correções
- Recria o cache de permissão do usuário no momento que ele acessa a entidade

## [7.5.58] - 2025-08-05
### Correções
- Corrige exibição e validação de campos condicionais dependentes em múltiplos níveis
- Corrige exibição das informações de campos condicionados na configuração dos anexos

## [7.5.57] - 2025-08-04
### Correções
- Evita que a listagem de oportunidades quebre quando exista um erro em alguma coluna

## [7.5.56] - 2025-08-01
### Correções
- Corrige erro que impedia o acesso à inscrição quando não havia campos liberados para o avaliador e o valor retornado era null
- Corrige erro no cálculo da pontuação total na tela de avaliação.

## [7.5.55] - 2025-07-14
### Correções
- Ajusta cenUserSend() na entidade registration, evitando falso bloqueio causado por erros anteriores no formulário

## [7.5.54] - 2025-07-10
### Correções
- Ajusta o método appendMetadata na classe ApiQuery para repassar corretamente os parâmetros de definição durante o processo de unserialize

### Melhorias
- Ajusta unserialize dos campos de tipo agent-owner-field, agent-collective-field e space-field para melhorar a performace

## [7.5.53] - 2025-06-02
### Correções
- Ajusta verirficação de permissão para baixar arquivos ZIP das inscrições

## [7.5.52] - 2025-05-29
### Correções
- Corrige a validação do fluxo de envio da inscrição para considerar o modo de edição de inscrição no componente registration-action

## [7.5.51] - 2025-05-29
### Melhorias
- Implementa endpoint que gera o arquivo ZIP dos anexos da inscrição em tempo real e realiza o envio direto para download
- Ajusta o componente registration-tab para requisitar os anexos da inscrição via novo endpoint createZipFiles()
- Adiciona link para download do arquivo ZIP com os anexos da inscrição na planilha de inscritos

### Melhorias não funcionais
- Remove a geração do arquivo ZIP com os anexos do fluxo de envio da inscrição
- Implementa o método getMimeType() na classe Utils, responsável por retornar o MIME type de um arquivo.
- Utiliza o método getMimeType() para obter o MIME type dos arquivos durante o processo de upload.
- Implementa configuração que permite definir quais tipos de MIME devem ser bloqueados.
- Atualiza a validação de MIME types para utilizar a lista not_allowed_mime_types definida nas configurações

### Correções
- Ajusta o fluxo de upload para exibir corretamente os erros de validação retornados
- Corrige a exibição indevida de mensagem no formulário de inscrição com prazo final expirado
- Ajusta tradução dos termos Sim e Não do campo pessoa idosa  no componente agent-data-1

## [7.5.50] - 2025-05-23
### Correções
- Ajusta planilha de inscritos, para conter dados das cotas no momento da exportação

## [7.5.49] - 2025-05-23
### Correções
- Remove componente renew-lock da página de edição da inscrição

## [7.5.48] - 2025-05-22
### Melhorias
- Implementa classe responsável por fazer o parse dos dados enviados para exportação de planilhas, garantindo acesso em profundidade aos objetos.
- Aplica a nova classe de parse de dados para acessar corretamente os objetos de inscrição durante a exportação de planilhas de inscritos.

### Correções
- Impede a exibição dos botões de ação do formulário de inscrição para o proponente após o encerramento do prazo de edição.
- Ajusta a permissão canUserModify() da inscrição para impedir alterações no formulário após o encerramento do prazo de edição.

## [7.5.47] - 2025-05-21
### Correções
- Corrige erro que impedia a exibição do botão "Carregar mais" na lista de inscritos  em editais com múltiplas fases
- Corrige erro na permissão can(Registration.view) no módulo de suporte

## [7.5.46] - 2025-05-20
### Melhorias
- Melhora a interface da timeline de acompanhamento da inscrição para exibir a data de encerramento do prazo de edição, quando houver campos liberados para edição para o usuário.
- Implementa endpoint para atualizar o resumo das avaliações dos avaliadores na configuração de avaliação.

### Coreeções
- Garante que administradores do edital possam conceder permissão de edição em campos das inscrições.

## [7.5.45] - 2025-05-19
### Correções
- Evita que arquivos que não tenham sido corretamente salvos no sistema de arquivo sejam salvos no banco de dados
- Corrige definição do Controller::getData para requisições não GET

## [7.5.44] - 2025-05-16
### Correção
- Corrige erro que impedia a exibição das fases na aba de suporte da oportunidade para o agente de suporte.
- Corrige erro que impedia a listagem de inscrições na aba de suporte quando o agente estava vinculado como suporte em uma fase de coleta de dados posterior à fase inicial.

## [7.5.43] - 2025-05-16
### Correções
- Corrige momento em que o componente opportunity-claim-form é importado para evitar conflitos

### Melhorias nao funcionais
- Na gestão de usuários, nos card's que listam os agentes, insere ícone que identifica quem é o agente principal

## [7.5.42] - 2025-05-13
### Melhorias não funcionais
- Implementa método no Entity.php para devolver as permissões do usuário sobre a entidade
- Melhora texto do botão da função de edição de inscrição que da acesso ao formulário
- Melhora mensagens na ficha de inscrições para casos de inscrições ainda nao enviadas

### Correções
- Corrige problema que impedia o botão de editar a inscrição de ser exibido fora da primeira fase
- Ajusta permissão para que não permita o usuário enviar a inscrição fora do prazo mesmo tendo enviado anteriormente dentro do prazo

## [7.5.41] - 2025-04-23
### Melhorias
- Atualiza arquivos de tradução para Espanhol

### Correções 
- Corrige erro que disparava um wraning no método que atualiza o resumo das avaliações

## [7.5.40] - 2025-04-10
### Correções 
- Remove bloqueio de modificação de avaliações quando a inscrição esta com status diferente de pendente
- Corrige erro que impedia a listagem das tabelas de inscrições e avaliações

## [7.5.39] - 2025-04-09
### Melhorias não funcionais
- nova propriedade no componente home-map possibilitando que seja configurado para exibir somente espaços ou somente agentes

## [7.5.37] - 2025-04-07
### Correções
- Remove filtro de selos no método que limpa os filtros na tela de busca de espaços
- Evita que avaliador consiga modificar uma inscrição que não esta com status pendente
- Corrige erro que passava a inscrição para pendente quando se usava a opção viability na avaliação tecnica

## [7.5.36] - 2025-04-04
### Melhorias não funcionais
- Implementa novos hooks na tela de busca de espaços para possibilitar a criação de novo filtros apartir de plugins e temas
- Implementa novos hooks no controller Search para possibilitar a interceptação e manuseio das p pseudo-querys de busca 

## [7.5.35] - 2025-04-02
### Melhorias
- Deixa o card da commisão de avaliação nas configurações com mais informações para ficar evitende qual agente está como avaliador

### Melhorias nao funcionais
- Implementa slot no componente select-entity para facilitar a amnipulação das opções exibidas

### Correções
- Evita que seja possivel inserir agentes que nao sejam agentes de perfil como avaliador
- Implementa mc-update que garante que todos os avaliadores sejam sempre os agentes principais das contas

## [7.5.34] - 2025-04-02
### Correções
- Corrige exibição de eventos no mapa da busca de eventos

## [7.5.33] - 2025-03-31
### Correções
- Corrige a exportação de planilhas para tratar os valores dos critérios da avaliação técnica como texto, assegurando a exibição correta de valores zerados
- Resolve um problema que impedia o carregamento da lista de inscritos quando a opção `considerQuotasInGeneralList` não estava configurada

## [7.5.32] - 2025-03-24
### Correções
- Insere na lista de ENUM's a permissão applySeal

## [7.5.31] - 2025-03-20
### Melhorias
- Melhorias de performance no processamento de permission cache
- Melhorias de performance na view evaluations e no endpoint findEvaluations

## [7.5.30] - 2025-03-20
### Correção
- Corrige exibição dos campos de dados bancários e data de nacimento na visualização da inscrição

### Melhorias
- Aplica lock na sincronização de inscrição para impedir duplicidade de registros

## [7.5.29] - 2025-03-20
### Melhorias
- Faz com que o componente select-entity exiba as entidades por ordem alfabética

## [7.5.28] - 2025-03-14
### Correção
- Corrige slug do método de avaliação habilitaçào documental
- Corrige erro que impedia a paginação das inscrições com o botão carregar mais na lista de inscritos e suporte
- Ajusta a permissão canUserSent() da inscrição para permitir que o proponente envie a inscrição após o prazo, caso já a tenha enviado anteriormente dentro do período vigente.

## [7.5.27] - 2025-02-27
### Correção
- Corrige a exibição do status da entidade no componente de tabelas 'entity-table'
- Executa register do thema na execução dos JOB's quando o ambiente conta com subisites
- Corrige a exibição do tipo da entidade no componente de tabelas 'entity-tabele'
- Corrige a exibição do campo 'Localização pública' no componente de tabelas 'entity-table'

### Melhorias
- Faz com que o componente space-table retorne todos os dados que estão devidamente registrados na entidade espaços

## [7.5.26] - 2025-02-25
### Correção
- Ajusta o embedTools.js para enviar valores de objetos já limpos, removendo $$hashKey do Angular
- Corrige erro nas verificações de campos condicionais do formulario de inscrição

## [7.5.25] - 2025-02-24
### Correções
- Corrige erro que impedia a exibição de campos do formulario na tabela de inscritos

## [7.5.24] - 2025-02-21
### Correções
- Corrige erro ao exportar as taxonomias na planilha de agentes

#### Melhorias
- Insere colunas das taxonomias Segmento e Função na tabela de agentes

## [7.5.23] - 2025-02-20
#### Correções
- Corrige problema erro ao carregar a tabela de inscrição

#### Melhorias Não funcionais
- Implementa cache no retorno da listagemd e inscrições elegíveis a cotas

## [7.5.22] - 2025-02-14
#### Melhorias
- Ajusta a tabela de agentes nas telas de busca para exibir todos os campos, respeitando a privacidade e as permissões do usuário

## [7.5.21] - 2025-02-12
#### Correções
- Evita que aconteça erro na exportação de planilhas com valores que começam com o caractere '='

## [7.5.20] - 2025-02-07
#### Correções
- Limpeza do cache de usuário antigo na mudança de propriedade em uma entidade

## [7.5.19] - 2025-02-03
#### Melhorias
- Possibilita condicionar campos com a pergunta "Vai concorrer às cotas?"

## [7.5.18] - 2025-01-29
#### Correções
- Corrige contagem de entidades na api, que ficava distorcida dependendo dos filtros
- Insere mensagem na single de inscrição notificando quando o proponente não enviou a inscrição dentro do prazo

## [7.5.17] - 2025-01-21
### Correções
- Correção ortográfica nos labels dos select de ordenação

## [7.5.16] - 2025-01-21
### Correções
- Corrige ordenamento das colunas relacionadas aos campos do formulário

## [7.5.15] - 2025-01-21
### Melhorias
- Faz com que a as colunas da planilha de inscritos sejam exportadas na ordem do formulário

## [7.5.14] - 2024-12-04
### Correções
- Corrige erro que ocorre na propagação do sentTipestemp das inscrições entre fases

### Melhorias Não funcionais
- Implementa configuração que permite desabilitar o envio de emails de criação e envio de inscrições

## [7.4.26-minc3] - 2024-12-03
### Melhorias
- Aumenta o tamanho de arquivos para upload.
### Correções
- Corrige exibição do limite de tamanho dos arquivos para upload.

## [7.5.13] - 2024-11-30
### Correções
- Ajusta db-update que trata a duplicidade na tabela de avaliações

### Melhorias
- Possibilita reestruturar a query de consulta do SpreadsheetJob via hook
- Possibilita que seja possivel reabrir as avaliações após a fase publicada

## [7.4.26-minc2] - 2024-11-29
### Melhorias
- Implementa compatibilidade com CAPTCHA da Cloudflare, mantendo retrocompatibilidade com CAPTCHA do Google
- Formata os dados bancários na consulta de inscrição e na geração de listagem CSV

### Correções
- Corrige exibição do nome do projeto na listagem CSV para valores vazios que suprimia a coluna em questão e desalinhava as demais

## [7.5.12] - 2024-11-28
### Correções
- Corrige erro que quebrava a edição e visualização da oportunidade pela falta de vagas configuradas em uma faixa

### Melhorias
- Cria configuração que possibilita a exibição da região de integração na edição do agente

### Melhorias não funcionais
- Implementa db-update para criação de índice na tabela de avaliações, garantindo a prevenção de avaliações duplicadas para o mesmo avaliador

## [7.5.11] - 2024-11-21
### Correções
- Implementa db_update para atualizar a coluna parent_id do agente com id do agente principal
- Corrige erro no calculo de vagas no módulo de cotas
- Corrige erro que impede que o botão de configurar cotas fique ativo
- Corrige erro que impede a listagem de aplicativos via API

## [7.5.10] - 2024-11-19
### Correções
- Corrige exibição do bloqueio de entidade na configuração de formulário
- Corrige exibição do nome do avaliador no formulário de avaliação documental
- Corrige envio do id do usuário no formulário de avaliação documental
- Corrige inicialização da segunda fase de avaliação criada
- Corrige erro ao exibir o título das télas FAQ
- Corrige definição do parent_id do agente quando o mesmo é criado com algum usuário autenticado

### Melhorias
- Implementa aviso para sinalizar quando o total de vagas distribuídas por território exceder o total de vagas do edital
- Implementa aviso para sinalizar quando o total de vagas para cotistas exceder o total de vagas do edital
- Implementa aviso para sinalizar quando o total de vagas do edital não estiver preenchido e bloquear a opção de inserir configurações de cotas e distribuição por território

## [7.5.9] - 2024-11-02
### Correções
- Corrige exibição de campos visíveis para os avaliadores no formulario de avaliação
- Garante que as faixas/linhas não sejam cadastradas com espaços
- Corrige erro na importação de formularios que embaralhava anexos condicionados aos tipos de proponentes
- Corrige erro ao marcar uma notificação como lida
- Corrige processamento de cache para agentes administradores de edital

### Melhorias não funcionais
- Implementa db-update que limpa entradas duplicadas na tabela pcache e cria novos indices
- Implmenta novos hooks na tela de configuração de fases

## [7.5.8] - 2024-11-01
### Correções
- Retorno dos metadados da consulta do endpoind findRegistrations para consultas em fases de avaliaçào técnica
- Corrige duplicidade na exportação de inscrições de fases de avaliação técnica
- Evita enfileiramento duplicado da mesma entidade para o reprocessamento do pcache

## [7.5.7] - 2024-10-30
### Correções
- Corrige erro que na listagem de campo no componente de campos visiveis para os avaliadores
- Corrige erro na exportação de planilhas de avaliação documental
- Corrige erro de duplicidade na exportação de planilhas de avaliação técnica

## [7.5.6] - 2024-10-23
### Correções
 - Corrige visibilidade do botão de enviar avaliações na página de avaliações
 - Corrige exibição da planilha de inscrições, inserindo a coluna 'Nome do projeto'
 - Corrige botão de reabrir avaliação quando há erros de validação na avaliação
 - Corrige mensagem de erro do componente de upload de arquivo
 - Remove o botão de baixar rascunhos da tabela de inscrições
 - Correção no campo de ordenação da tabela de inscrições 
 - Evita que as consultas na API fiquem sem ordenação quando é utilizada uma propriedade com valores vazios ou iguais

### Melhorias
 - Melhora a performance da geração da planilha de inscrições

## [7.5.5] - 2024-10-21
### Correções
 - Adiciona cache na compilação do css do customizador de temas dos subsites
 - Evita o reprocessamento do cache do avaliador toda vez que ele termina uma avaliação
 - Correções e reformatações na planilha de avaliações
 - Corrige ordenação dos campos no componente de seleção de campos visíveis para os avaliadores
 - Corrige salvamento da seleção de anexos visíveis para os avaliadores
 - Correções no formulário de avaliação técnica
 - Corrige caixa com resumo da fase de avaliação para avaliação técnica que ainda não teve avaliações

### Melhorias
 - Melhora o enfileiramento e reprocessamento de caches de permissão (pcache), diminuindo o tempo de processamento

## [7.5.4] - 2024-10-11
### Correções
- Impede que o javascript das tabelas quebre quando um objeto não é retornado pela API
- Evita que o ranqueamento das cotas quebre quando o número de vadas do edital não está definido

## [7.5.3] - 2024-10-11
### Correções
- Corrige erro na listagem de avaliações por ainda nao ter avaliações feitas
- Corrige erro na seleção dos campos visíveis para o avaliador
- Cirrige erro no ranqueamento de cotas caso não exista percentual de vagas definido

### Melhorias
- Implementa registro de histórico de revisões para os projetos
- Ajusta permissão de deleção de agentes para permitir que admnistradores possam deletar agentes de perfil
- Faz com que o botão de excluir entidades no card da gestão de usuários seja exibido para qualquer usuário do grupo admin
- Altera distribuição de inscrições de novos avaliadores - por padrão, novos avaliadores não recebem inscrições para avaliar

## [7.4.26] - 2024-10-11
### Melhorias
- Permite que o dono da inscrição visualize as suas inscrições em rascunho mesmo que o período naoe steja aberto
- Corrige busca de agentes de inscrição no painel Minhas Inscrições
- Evita que seja exibido o resumo dos agentes caso a inscrição ainda nao esteja enviada
- Permite que na tela de acompanhamento da inscrição tenha acesso ao formulario qualquer pessoa que tenha permissão de visualização

## [7.5.2] - 2024-10-10
### Correções
- Corrige distribuição de cotas dentro das faixas de modo a garantir o número de vagas dentro de cada faixa
- Corrige filtros das tabelas das entidades das páginas de busca

## [7.4.25] - 2024-10-08
### Melhorias
- Implementa novos hooks no painel de controle

## [7.4.24] - 2024-10-07
### Correções
- Deleta pasta do plugin MultipleLocalAuth 

## [7.4.23] - 2024-10-04
### Correções
- Corrige erro que deixa gestor da oportunidade sem permissão de modificar uma inscrição enviada

## [7.5.1] - 2024-10-03
### Correções
- Corrige exibição do tipo de avaliação na listagem de avaliações disponíveis para o avaliador
- Corrige erros no processo da avaliação documental
- Ajusta a entity-field para interpretar corretamente campos do tipo 'readonly'
- Corrigir erro que impedia a listagem de campos para um agente de suporte

## [7.4.22] - 2024-10-01
### Correções
- Corrige erro ao definir comissão de avaliação pelo gestores de oportunidades 
- Corrige erro na criação de anexos

### Melhorias
- Implementa novos hooks na single e edit do agente

## [7.4.21] - 2024-10-01
### Melhorias
- Implementa o método getHumanReadable no Entity.js para facilitar a exibição de valores de metadados que possuem listas predefinidas, transformando-os em formatos mais legíveis para o usuário

## [7.4.20] - 2024-09-27
### Correções
- Corrige o erro que impede a distribuição de avaliação com base no número final da inscrição

## [7.5.0] - 2024-09-25
### Novas funcionalidades
- **Bloqueio de edição de entidades**: impede que dois usuários diferentes editem a mesma entidade simultaneamente.
- **Customizador do tema BaseV2 para subsites**: permite a configuração de cores, imagens, textos, posição do mapa, entre outros.
- **Nova exportação de planilhas**
  - Permite que o usuário escolha o formato do arquivo exportado entre `.csv`, `.xlsx` e `.ods`.
  - Processamento em segundo plano, enviando o link para download do arquivo por e-mail quando a planilha estiver pronta.
- **Edição de inscrições enviadas**: possibilita ao gestor configurar um ou mais campos de uma determinada inscrição, por um tempo definido, permitindo que o proponente os modifique sem precisar reabrir a inscrição completa como rascunho.
- **Visualização de entidades em tabelas na página de busca**: para administradores do sistema, com botão para exportar planilhas com as entidades filtradas.
- Nova opção para o gestor solicitar o avatar do agente responsável no formulário de inscrição.
- Implementada a possibilidade de exigir que o proponente defina uma imagem de avatar no momento da inscrição.
- Implementada nova tela para configuração dos agentes de suporte.
- Implementada a exibição da data de envio das avaliações.
- O endpoint `opportunity/findRegistrations`, quando ordenado por `@quota`, agora retorna as cotas aplicadas, os critérios de desempate e a região das inscrições.

### Melhorias
- Novas perguntas no FAQ e botões de ajuda na interface
- Salva a revisão dos campos dos formulários de oportunidades, tornando possível a auditoria das modificações.
- Refatoração dos campos *datepicker* e *datetimepicker* para melhorar a usabilidade.
- Tornados os campos CPF e CNPJ somente leitura.
- Redesign da tabela de avaliações.
- Refatoração na configuração de cotas, permitindo escolher os campos que representam as cotas por tipo de proponente, evitando conflitos.
- Refatoração na configuração de distribuição de vagas por território, permitindo definir quais campos representam a região para cada tipo de proponente.
- Refatoração no cálculo das cotas, garantindo seu respeito dentro de cada faixa/linha e região.
- Implementado *slot* no `entity-table` para permitir a substituição do filtro por palavra-chave.
- Implementado o método `detectDateFormat()` no *Utils* para detectar o formato de uma data.
- Implementada nova tabela de listagem de avaliações.
- Exibidas, na tabela de inscrições, colunas mostrando em quais cotas o proponente foi incluído, os critérios de desempate aplicados e a região do proponente.
- Implementado novo componente de configuração de campos visíveis para o avaliador.

#### Refatoração das políticas afirmativas
- Os percentuais configurados para as cotas agora são garantidos dentro das regiões e faixas/linhas de inscrição.
- A configuração dos campos que representam os valores utilizados para identificar os cotistas e a região do proponente deve ser feita para cada tipo de proponente configurado.

### Correções
- Impedida a exibição da coluna "Agente Responsável" no componente `opportunity-evaluation-table` quando a configuração de campos visíveis não permite o resumo dos agentes.
- Corrigida a `API.js` para que o `rawProcessor` funcione corretamente.
- Corrigida a atualização de status da entidade após a publicação.

### Melhorias não funcionais
- Atualizado o PHP para a versão 8.3.
- Atualizadas bibliotecas PHP.
- Possibilidade de configurar metadados como `readonly`, que após definidos, não podem ser alterados por usuários comuns.
- Exibida a coluna "Nome do Avaliador" na tabela de listagem de avaliações.
- Quando a oportunidade é multifases e ocorre uma alteração na propriedade, essa mudança agora reflete nas fases subsequentes.

## [7.4.19] - 2024-09-25
### Correções
- Corrige getter nextPhase para evitar que entre em loop infinito

## [7.4.18] - 2024-09-24
### Correções
- Corrige sincronização das inscrições entre fases
- Corrige exibição da descrição no campo 'Telefone do Brasil'

## [7.4.17] - 2024-09-23
### Correções
- Corrigida a criação de eventos semanais e mensais.
- Corrigido o uso do *hook* no método `sendValidationErrors`.
- Corrigida a exibição dos nomes dos campos durante a validação de erros no formulário de inscrição.
- Corrigido para que as alterações de propriedade das entidades funcionem e sejam salvas corretamente.
- Corrigidas as verificações de exibição dos resumos de agentes, projetos e espaços para o avaliador.
- Corrigido *db-update* que migra valores das colunas do tipo *array* para o tipo *json*.

### Melhorias não funcionais
- Implementados novos *templateHooks* e *componentHooks*.
- Ativada a criação de *setters* via *hook* na entidade de registro.
- Implementado *db-update* para corrigir erro causado por valores inválidos na tabela `request`.

## [7.4.16] - 2024-09-04
### Correções
- Corrige exibição do campo pessoa com deficiência atravez do embedTools
- Corrige mc-update que atualiza os dados do campo pessoa com deficiência nas inscrições e agentes
- Corrige a pré-visualização do formulário de inscrição
- Corrige exibição do botão excluir em campos de anexos que estão obrigatório
- Corrige exibição do botão enviar anexo para ficar sempre visível quando o usuário já selecionou um arquivo

## [7.4.15] - 2024-08-23
### Correções
- Corrige trigger da criação de oportunidade para definir os valores default das colunas registration_ranges, registration_categories e registration_proponent_types
- Remove alguns debugs

## [7.4.14] - 2024-08-22
### Correções
- Corrige a exibição do campo "Pessoa com Deficiência" na exportação de planilhas, evitando a exibição de valores nulos
- Corrige a serialização do campo @ "Pessoa com Deficiência" para evitar que salver valores nulos
- Corrige perda de configuração de categorias, faixas e tipos de proponente ao criar terceira fase de avaliação

## [7.4.13] - 2024-08-14
### Melhorias
- Atualiza bibliotecas PHP
- Identifica os botões das ações da tela de avaliações por cores

### Correções
- Corrige erro no carregamento dos subprojetos na single de projetos
- Ajusta o provider OpauthAuthentik para resetar a sessão quando existir error retornado por parte do Authentik
- Corrige exibição do embedTools de configurações de critérios da avaliação de qualificação documental

## [7.4.12] - 2024-07-25
### Correções
- Corrige erro que deixava a condicionalidade dos campos/anexos ativada ao editar, mesmo ele não estando condicionado a outro
- Corrige erro na tabela de listagem de inscrições que impedia a listagem de todas as inscrições de oportunidades multifases
- Corrige erro do entity-field que impedia as opções serem exibidas e salvas quando se usava campo do tipo radio
- Corrige erro ao definir a latitude e longitude em campos do agente responsável que fazem sincronia com a inscrição (Campos @)
- Corrige erro que não deixava a autorização de publicar a localização atravez do formulario de inscrição em campos @
- Corrige o processo de limpeza do cache dos resumos de inscrições para que seja atualizado corretamente nas mudanças de status das inscrições
- Corrige sincronização de inscrição no botão do resumo de inscrições
- Faz o enfileiramento do job UpdateSummaryCaches no endpoint syncRegistrations para que atualize tambem o resumo de inscrições
- Corrige carregamento do menu 'Meu Perfil' no menu principal quando a pessoa esta deslogada
- Corrige erro no ranqueamento por cota que deixava o ranqueamento mal ordenado
- Melhora a funcionalidade de autosave do componente de bônus por pontuação
- Corrige a exibição do detalhamento das avaliações para mostrar a nota 'score' em vez de 'consolidatedResult', incluindo a soma dos bônus por pontuações aplicados
- Corrige o método isEligibleForAffirmativePolicies para não considerar bônus por pontuação
- Corrige o método applyPointReward para considerar corretamente os campos condicionais
- Persiste os dados do appliedPointReward após o cálculo de bônus por pontuações
- Garante que o método que busca valores recursivamente entre os campos de uma inscrição verifique as fases anteriores quando os valores não existirem na fase atual
- Corrige exibição dos valores de pessoas deficientes na tabela de inscrições
- Não considera cotistas com nota inferior a nota de corte

### Melhorias
- Ajusta filtros de avaliações na tela do avaliador possibilitando filtrar pelos status de avanço da avaliação
- Exibe o nome da cota no botão de adicionar campo

## [7.4.11] - 2024-07-10
### Melhorias
- Permite que seja feita a distribuição de avaliações por faixas
- Permite que seja feita a distribuição de avaliações por tipo de proponente

### Correções
- Permite que administradores de oportunidades que não sejam admin convidem avaliadores
- Corrige permissões para gestores de oportunidades que não sejam administradores do sistema remover, habilitar e desabilitar avaliadores
- Exibe o status de pendente para avaliadores que ainda não aceitaram ser avaliadores de uma oportunidade

## [7.4.10] - 2024-07-08
## Correções
- Corrige reatividade do componente mc-select
- Corrige exibição da categoria, tipo de proponente e faixa/linha para os avaliadores, deixando sempre visível
- Corrige ordem dos campos na lista de seleção dos campos visíveis para os avaliadores
- Corrige exibição de campo selecionado do componente de seleção quando há grupos de valores
- Evita que a página de avaliação quebre no caso de haver uma inscrição sem data de envio
- Permite que avaliadores avaliem inscrições mesmo com a fase publicada. O que importa é são as datas de avaliação.
- Corrige obtenção de metadados para inscrições da última fase que não foram selecionadas em todas as fases anteriores

## Melhorias
- Melhora o texto da modal de confirmação de avaliador explicando que todas as avaliações serão excluídas permanentemente.

## [7.4.9] - 2024-07-03
### Correções
- Corrige salvamento e tratamento dos links das redes sociais
- Correções e padronização nos estilos das modais
- Corrige exibição de campo numérico com valor zero em fases
- Corrige edição, por usuários de suporte, de campos opcionais não preenchidos em inscrições

### Melhorias
 - Adiciona a rede social tiktok

## [7.4.8] - 2024-06-26
### Correções
- Corrige exibição da categoria na planilha de lista de inscrições
- Corrige exibição do botão de preencher formulário na aba de ficha de inscrição
- Corrige quebra em consultas da API quando passado o nome da classe com uma barra inicial
- Corrige formulário de configuração de campo do formulário que quebrava em algumas situações

### Melhorias
- Adiciona novas colunas na planilha de lista inscrições: Tipo de proponente e Faixa/Linha
- Adiciona nome da fase de coleta de dados na página de preenchimento do formulário de inscrição

## [7.4.7] - 2024-06-24
### Correções
- correção no db-update que corrige os valores das colunas registration_proponent_types, registration_ranges e registration_categories das oportuniodades
- Corrige erro que impede os botões de ações das avaliações serem exibidos para o avaliador
- Corrige exibição condicional de campos de faixas e tipos de proponente

### Melhorias não funcionais
- Implementa método para recriar o ponteiro das inscrições entre fases
- Implementa endpoint para recriar o ponteiro das inscrições entre fases

## [7.4.6] - 2024-06-21
### Melhorias
- Possibilita que o proponente selecione faixa, tipo de proponente e categoria após criar a inscrição quando esses forem configurados na oportunidade posteriormente a criação da inscrição
- Impede a remoção de faixas, categorias e tipos de proponentes que estejam sendo utilzadas em condicionais de campos ou inscrições
- Implementa db-update para padronizar as de tipo de proponente, faixas e categorias das oportunidades quando estão vazias
- Ajusta para evitar que dados vazios sejam inseridos nas configurações de cotas e pol´titicas afirmatívas

### Correções
- Melhora processamento do resumo de avaliações
- Só exibe categoria, tipo de proponente e faixa na singe da inscrição quando há essa informação
- Garante que o resumo das avaliações seja montado somente se existir avaliações mapeadas
- Corrige modal de aplicar avaliações técnicas

## [7.4.5] - 2024-06-17
### Melhorias
- Melhora exibição do header da tabela de publicação de resultados
- Botão para recriar caches de permissão das entidades na página de gestão de usuários

### Correções
- Corrige erro no carregamento da single de projetos
- Ajusta exibição dos campos do tipo checkebox do formulário
- Corrige endpoit apiFindRegistrations para que um usuario comum posso ver as inscrições na fase de publicação de resultado
- Corrige formulário de inscriçào em casos onde foi configurado tipo de proponente ou faixa após envio de inscrições
- Ajusta distribução de avaliações através dos finais das inscrições para que seja possível usar mais caracteres
- Evita que seja possível selecionar sub-agentes como administradores de entidades
- Corrige atualização do campo pessoa idosa
- Ordena os termos das entidades em ordem alfabética
- Só exibe categoria, tipo de proponente e faixa quando há essa informação na inscrição
- Validação da área de interesse das fases de coleta de dados
- Serialização de roles do usuário logado as vezes quebrando a página de gestão de usuários
- Implementa mc-update para garantir/corrigir que o campo de pessoa idosa corresponda com a data de nascimento fornecida no cadastro do agente
- Ajusta importação e exportação do formulário para garantir que as faixas e tipos de proponentes sejam enviados
- Corrige validação de erros dos metadados de inscrições
- Corrige validação de erros para campos não visíveis

## [7.4.4] 2024-06-12
### Correções
- Corrige lista de inscrições da publicação de resultado final
- Corrige exibição dos botões de baixar rascunhos e baixar lista de inscrições

## [7.4.3] 2024-06-11
### Correções
- Reordena db-updates para evitar problemas com colunas e tabelas nao criadas
- Corrige db-update que ajusta configurações dos campos das inscrições

## [7.4.2] 2024-06-11
## Correções
- Ajusta getter lastPhase() na inscrição para que quando for a última fase na inscrição base, ele consiga devolver a entidade de forma correta
- evita que a single da inscrição se quebre quando nao existe data de envio da inscrição

## [7.4.1] 2024-06-10
### Melhorias
- Implementa hook no método registerRegistrationMetadata da oportunidade, para possibilitar incremento de novos registros atrevéz de plugins e módulos
- Implementa novos hook's para possibilitar manipulação da tela de listagem de fases
- Implementa possibilidade de definir mascaras em inputs do entity-field
- Implementa contante global mcTabActive para guadar a aba que o mc-tab está selecionada
- Implementa getter lastPhase() para as inscrições, possibilitando recuperar a entidade da inscrição na ultima fase
- Implementa hook no metodo getValidationErrors possibilitando a mainipulação final dos erros
- Melhora fluxo das mensagens de validação de erros da inscrição
- Melhorias na interface e filtro na lista de inscrições da página de avaliação
- Melhora performance do componente home-opportunities

### Correções
- Corrige erro no carregamento do formulário de avaliação para o avaliador
- Ajusta estêncil do upload de imagem para carregar ja no tamanho máximo permitido
- Corrige db-update que atualiza legado da distribuição de avaliaçações por categoria
- Corrige db-update que cria as colunas eligible e score
- Corrige remoção de abas do componente mc-tabs
- Corrige link dos botões de acessar inscrição na lista de inscrições da página de avaliação
- Possibilita a configuração de metadados com opções value => label com valores numéricos através da flag `numericKeyValueOptions`

### Melhorias não funcionais
- Refatora script start.sh e middleware ExecutionTime para fornecer um log mais limpo para o desenvolvedor

## [7.4] 2024-05-28
### Novas funcionalidades
- Adiciona campos **total de vagas** e **valor total** nas oportunidades
- Implementa funcionalidade de **faixas/linhas** de inscrição nas oportunidades, onde é possível configurar valores de premiação e número de vagas e que, quando configurado, fará com que o proponente tenha que escolher uma faixa de inscrição no momento da inscrição
- Implementa funcionalidade de **tipos de proponente** para inscrição nas oportunidades que quando configurado fará com que o proponente tenha que escolher um tipo de proponente no momento da inscrição
- Implementa funcionalidade de **critérios de desempate** nas fases de avaliação técnica
- Implementa funcionalidade de **cotas** nas fases de avaliação técnica
- Renomeada a funcionaliade **políticas afirmativas** para **bônus por pontuação** na fase de avaliação técnica
- Implementa funcionalidade de **distribuição de inscrições por região** nas fases de avaliação técnica
- Reimplementa da **tabela de listagem de inscrições**, com uma nova interface e uma variedade de opções de ordenação e filtros
- A lista de inscrições da última fase agora exibe todas as inscrições enviadas na primeira fase, deixando claro onde na listagem onde a inscrição foi deixada como suplente, não selecionada ou invalidada
- Implementa botão de **aplicar avaliações** para **avaliações técnicas**
- Implementa exibição de **parecer** na **avaliação documental**
- Implementa exibição de **parecer** na **avaliação qualificação documental**
- Implementa campo de dados bancários vinculado ao agente responsável via campo @
- Implementa botão que faz a sincronia das inscrições entre as fases

### Melhorias
- Adicionado novo ícone para o histórico de alterações.
- Adiciona data de envio da inscrição na tela de impressão da ficha
- Insere a opção de alterar o tipo dos agentes no modo de edição do perfil quando o usuario logado tem essa permissão
- Exibe campo de pessoa idosa na single do agente
- Implementa estêncil circular para definir tamanho do avatar durante o recorte
- Torna o preenchimento do nome da fase de avaliação opcional, definindo automaticamente o tipo de avaliação como nome
- Possibilidade de passar vários termos para a busca por palavra-chave, separando-os por ponto e vírgula
- Melhoria de performance na criação de novas revisões, deixando o salvamento de todas as entidades mais rápidas
- Faz com que seja possivel clicar no nome da entidade para acessar a single da mesma
- Em oportunidades multifases, redireciona o usuário para primeira fase caso ele tente acessar via url a edição de oportunidades posteriores
- Melhora texto de boas vindas padrão da plataforma
- Faz com que a data de envio da inscrição se propague entre as fases

### Correções
- Corrige seleção de relacionamentos OneToOne
- Corrige erro da instalação do npm após o node.
- Corrige extrações de planilhas em excel das entidades via API
- Corrige erro na exibição do paracer técnico da avaliação técnica, quando nao existe avaliações enviadas
- Ajusta em ordem alfabética os tipos de entidades nas entidades opportunity, space e project
- Ajusta o disparo de e-mails de criação e envio da inscrição para que sejam feitos em toda fase da coleta de dados
- Corrige permissão de visualização de arquivos privados
- Ajusta métodos de listagem de fases para devolver tambem os arquivos das fases
- Corrige configuração do crop da imagem do avatar
- Corrige método para limpeza de hooks
- Corrige aplicar filtros para pesquisa de eventos
- Faz as abas `com permissão` das entidades do painel listarem também as entidades em rascunho

### Melhorias não funcionais
- Implementa novos componentes vuejs para implementação de tabelas (entity-table)
- Nova lib instalada (league/csv), para manipulação de arquivos csv.
- Log de hooks agora exibe um backtrace
- Adiciona novos índices para melhorar a performance global do sistema
- Atualiza bibliotecas PHP e JS

## [7.3.58] - 2024-05-22
### Correções
- Remove webmanifest para evitar erros no carregamento atravez do safari

## [7.3.57] - 2024-05-17
### Melhorias
- Não solicita o campo País em ambientes com a configuração statesAndCitiesCountryCode definida como BR

### Correçoes
- Corrige mascaras dos telefones no cadastro dos agentes para que aceite telefones residênciais e celulares

## [7.3.56] - 2024-05-16
### Melhorias
- Padroniza altura dos cards das entidades da home 

## [7.3.55] - 2024-05-14
### Correçoes
- Faz com que na single perfil, seja exibito os projetos relacionados 
- Corrije erro que impede a exibição de projetos na listagem devido a falta do tipo

### Melhorias
- Na single do agente, ordena as oportunidades vinculadas pela data de encerramento de forma ascendente

## [7.3.54] - 2024-05-13
### Correçoes
- Aplica internecionalização na tela de edição de eventos

## [7.3.53] - 2024-05-13
### Correçoes
- Ajusta o enfileiramento da folha de estilo que controla os termos de uso e privacidade

## [7.3.52] - 2024-05-08
### Correçoes
- Corrige erro que impedia o carregamento das categorias no filtro das tabelas de inscrições e avaliações

## [7.3.51] - 2024-04-19
### Melhorias
- Adiciona o campo Comunidade tradicional para ser possível gerar gráficos no módulo de relatórios

## [7.3.50] - 2024-04-18
### Correçoes
- Corrige erro ao pegar resumo das avaliações de uma oportunidade sem avaliações
- Insere opção de alterar a descrição longa da oportunidade na tela de edição

## [7.3.49] - 2024-04-16
### Correçoes
- Corrige problema que conflitava um agente gestor com usuarios do suporte

## [7.3.48] - 2024-04-12
### Correçoes
- Corrige problema causado pela criação da pasta DoctineProxies como root
- Cria db-update para corrigir status da fila de criação de cache de permissão no start da aplicação

## [7.3.47] - 2024-04-11
### Correçoes
- Remove caracter desnecessário

## [7.3.46] - 2024-04-10
### Correçoes
- Corrige ortografia da palavra Eventos escrita errada em algumas telas

## [7.3.45] - 2024-04-09
### Correçoes
- Cria método register() necessário no Theme.php do BaseV1

## [7.3.44] - 2024-04-09
### Correçoes
- Corrije o salvamento dos dados de DeoDivision

## [7.3.43] - 2024-04-08
### Correçoes
- Corrige erro no db-update das geo_divisions

## [7.3.42] - 2024-04-08
### Correçoes
- Corrige criação das geo divisões 

## [7.3.41] - 2024-04-04
### Correçoes
- Ajusta exibição dos resumos de inscrições na aba Inscrições e resultados
- Ajusta exibição dos resumos de inscrições da ultima fase Publicação final do resultado na aba Inscrições e resultados

## [7.3.40] - 2024-04-04
### Correçoes
- Corrige o retorno dos selos das oportunidades na api

### Melhorias
- Adiciona mensagem para o avaliador informando que o período de avaliação já se ecerrou
- Exibe todos os selos nos cards das entidades

## [7.3.39] - 2024-04-04
### Correçoes
- Corrige exibição da imagem do selo após a vinculação deste com uma entidade
- Oculta botão de carregar mais eventos quando não houver mais eventos a serem carregados

## [7.3.38] - 2024-04-04
### Correçoes
- Corrige paginação das ocorrências dos eventos

## [7.3.37] - 2024-04-02
### Correçoes
- Corrige campos @ das redes sociais

## [7.3.36] - 2024-04-02
### Correçoes
- Corrige hooks duplicados no componente mc-header

## [7.3.35] - 2024-04-01
### Melhorias
- Cria novos hooks no componente mc-header

## [7.3.34] - 2024-03-28
### Correções
- Corrige texto no modal de confirmação de criação de eventos

## [7.3.33] - 2024-03-21
### Correções
- Evita que um agente de suporte que tenha controle sobre o edital, seja redirecionado para o modulo de suporte ao acessar uma inscrição atrvéz da listagem de inscrições
- Corrige erro ao acessar a lista de inscrição sendo do grupo de suporte, mas nao ter permissões de acesso aos campos definidas

## [7.3.32] - 2024-03-20
### Correções
- Corrige exibição da label Área de atuação e Área de interesse nos cads de listagem de entidades

## [7.3.31] - 2024-03-20
- Corrige conflito do embedtools entre o módulo de relatórios e tabela de inscrições

## [7.3.30] - 2024-03-19
### Correções
-  Corrige filtro do módulo de relatórios

## [7.3.29] - 2024-03-15
### Correções
-  Corrige erro que quebrava exibição do texto isncrições abertas da seção oportunidades do momento

## [7.3.28] - 2024-03-15
### Correções
- corrige erro no carregamento do avatar na seção Oportunidades do momento

## [7.3.27] - 2024-03-13
### Melhorias
- Exibe a hora de início e fim das fases na listagem de fases das abas Configurações de fases e Inscrições e resultados

### Correções
- Corrige a sincronização de inscrições entre a fase de publicação de resultado e as demais
- Corrige erro do que impedia a mudança de status na listagem de inscrições

## [7.3.26] - 2024-03-11
### Correções
- Corrige filtro por status do módulo de relatórios
- Corrige visualização de relatórios de fases de avaliação

## [7.3.25] - 2024-03-11
### Melhorias
- Implementa aba para definir os avaliadores manualmente na single da inscrição

## [7.3.24] - 2024-03-06
### Correções
- Corrige exibição do botão publicar resultados e suas frases de advertência para que sejam exibidos e funcionais somente quando a fase estiver terminada
- Corrigido o erro que impedia o botão de exclusão da fase de coleta de dados de ficar ativo para uso
- Corrige erro na criação de fase de coleta de dados

## [7.3.23] - 2024-03-01
### Correções
- Corrige extração de planilha de inscritos para compatibilidade com o php 8.2

## [7.3.22] - 2024-03-01
### Correções
- Ajusta para que o terceiro banner carregue a imagem correta.

## [7.3.21] - 2024-03-01
### Correções
- Ajusta para que os os links do terceiro banner da home funcione.

## [7.3.20] - 2024-03-01
### Correções
- Corrige erro ao enviar avaliações do tipo qualificação documental.

### Melhorias
- Implementa opção de inserir um terceiro banner na home do mapas.

## [7.3.19] - 2024-02-26
### Correções
- Corrige exibição da data de fechamento dos editais no card de editais relacionados na single do agente 

## [7.3.18] - 2024-02-26
### Correções
- Corrige redirecionamentos do método de autenticação OpauthAuthentik

## [7.3.17] - 2024-02-23
### Correções
- Corrige redirecionamento após a autenticação
- Corrige componente de mudança de entidade vinculada das oportunidades

## [7.3.16] - 2024-02-23
### Melhorias
- Faz o botão "Entrar" sempre redirecionar para a página atual após a autenticação

## [7.3.15] - 2024-02-23
### Correções
- Cria aba para listar os subprojetos na entidade Project
- Ajusta tamanho do botão de inscreva-se 

## [7.3.14] - 2024-02-23
### Correções
- Ajusta estilização do componente que lista as áreas de interesse na single da oportunidade
- Remove duplicidade da mensagem de erro da falta de area de interesse no modal de criação de oportunidade
- Corrige texto do erro no campo 'área de interesse'

## [7.3.13] - 2024-02-22
### Melhorias
- Ajusta para que o crop do avatar inicie no tamanho da imagem quando a mesma for do tamanho correto do avatar

## [7.3.12] - 2024-02-22
### Melhorias
- Ajusta crop e stencil do avatar

## [7.3.11] - 2024-02-16
### Melhorias
- Faz com que a imagem de compartilhamento use a imagem da entidade corrente ao invez da padrão

## [7.3.10] - 2024-02-15
### Correções
- Executa a validação de erros da avaliação independentemente da mesma precisar ser enviada para validar
- Corrige erro ao abrir fase de inscrição, sem ter nehuma avaliação criada

## [7.3.9] - 2024-02-07
### Melhorias
- Corrige CHANGELOG.md

## [7.3.8] - 2024-02-07
### Melhorias
- Cria novos hooks na tela de edição dos agentes

## [7.3.7] - 2024-01-26
### Melhorias
- Inserir nova comunidade tradicional

## [7.3.6] - 2024-01-24
### Correções
- Corrige datas do CHANGELOG.md

## [7.3.5] - 2024-01-24
### Correções
- Corrige erro ao exibir resumo de uma fase de avaliação após a última correção não contemplar a lista de inscrição

## [7.3.4] - 2024-01-24
### Correções
- Corrige erro ao exibir resumo de uma fase de avaliação, quando existem 2 avaliações sequênciais

## [7.3.3] - 2024-01-23
### Melhorias
- Implementa revisões iniciais na entidade de oportunidades
- Implementa a criação de usuário atravéz do fake-autenticate

### Correções- Corrige erro na listagem de inscrições de um edital quando não exitia nehuma inscrição
- Corrige erro que ocorria no momento da publicação de resultado final ocasionado pela tentativa de enviar os e-mails
- Corrige filtros da api de oportunidades e projetos de subsites, fazendo só serem exibidos aqueles criados no subsite atual
- Corrige validação de metadados preenchidos com valores que o php, com cast para boolean, resolve como false (Ex: 0, [], '')
- Corrige criação de fase de coleta de dados que ficou quebrada após a implementação das áreas de interesse

## [7.3.2] - 2023-12-15
### Correções
- Corrige erro que conflitava edição de uma inscrição de um agente com permissão de avaliação e de suporte

## [7.3.1] - 2023-12-14
### Correções
- Corrige erro ao carregar ícone que exibe as novas notificações

## [7.3.0] - 2023-12-12
### Novas funcionalidades
- Possibilita a publicação do parecer de fases de avaliação documental para os proponentes

### Melhorias
- Insere a taxonomia área de interesse na intidade oportunidade

### Correções
- Redireciona o usuario para a primeira fase quando o mesmo tenta acessar a oportunidade com o id de uma fase posterior

### Ajustes
- Ajusta botão de sair do modo de edição das entidades para que o mesmo não salve a entidade

## [7.2.10] - 2023-12-06
### Correções
- Redireciona o usuario para a primeira fase quando o mesmo tenta acessar a oportunidade com o id de uma fase posterior

## [7.2.11] - 2023-12-07
### Correções
- Corrige erro no resumo de inscrições nas fases de avaliações, quando não existia inscrições a serem carregadas

## [7.2.10] - 2023-12-06
### Correções
- Corrige erro que fazia contagem errada nos cards coloridos de resumo das avaliações

## [7.2.9] - 2023-12-06
### Correções
- Corrige exibição dos resumos das inscrições nas fases de avaliações

## [7.2.8] - 2023-12-05
### Correções
- Corrige o carregamento das midias sociais nas entidades relacionadas a inscrição após a padronização das mesmas

## [7.2.7] - 2023-12-05
### Correções
- Ajusta erro de carregamento das medias sociais no formulário de inscrição apos a padronização

### Melhorias
- Melhora desempenho na verificação de exibição dos pareceres no acompanhamento da inscrição

## [7.2.6] - 2023-12-05
### Correções
- Corrige erro ao acessar acompanhamento de uma inscrição cuja o edital esta configurado para exibir os pareceres porem na inscrição existe avaliações enviadas

## [7.2.5] - 2023-12-04
### Melhorias
- Insere opção de selecionar o país no cadastro do agente deixando em aberto o preenchimento dos campos de estado e munícípio, caso nao seja selecionado um país diferente do Brasil

### Correções
- corrige a ordenação de inscrições em fases de avaliação técnica
- Corrige o problema que impedia a exibição dos pareceres da avaliação técnica ao publicar uma fase e configurar para que eles fossem exibidos.

## [7.2.4] - 2023-11-29
### Ajustes
- Faz com que ao selecionar o Estado e o município o pin do Mapa seja posicionado

### Correções
- Corrige erro de duplicidades no front da lista de inscrição

## [7.2.3] - 2023-11-28
### Novas funcionalidades
- Implementa configuração que possibilita Habilitar ou Desabilitar a exibição dos ids das entidades

## [7.2.2] - 2023-11-24
### Correções
- Corrige resolução do avatar das entidades no componente que exibe os avatares

## [7.2.1] - 2023-11-24
### Ajustes
- Faz com que o componente panel-entity-tabs retorne no status de publicado, todas as inscrições que estão no mínimo enviadas

## [7.2.0] - 2023-11-24
### Novas funcionalidades
- Possibilidade de configuração do sistema para autenticação com Authentik

### Ajustes
- Oculta a seção de destaque de oportunidades da home quando não há oportunidades ativas
- Modifica o tempo padrão de duração de sessão para 12 horas
- Implementa botão para acessar o formulário de inscrição de uma fase de coleta de dados diretamente na ficha de inscrição

## [7.1.4] - 2023-11-23
### Correções
- Corrige rota de acessos as avaliações no componente evaluation-card

## [7.1.3] - 2023-11-23
### Correções
- Corrige exebição dos botões que adicionam e remove as funções de usuarios

## [7.1.2] - 2023-11-23
### Novas funcionalidades
- Implementa filtro que possibilida a remoção dos rascunhos na lista de inscritos

### Correções
- Faz com que o select de seleção de funções apareça novamente na gestão de usuários

## [7.1.0] - 2023-11-15
### Novas funcionalidades
- Autenticação fake para desenvolvimento no BaseV2, para não necessitar do switch theme
- Adiciona nova tela "Minhas avaliações" no painel de controle
- Adiciona listagem de suportes disponíveis na tela principal do painel de controle
- No Thema do subsite, evita que quebre o codigo ao tentar criar a pasta do sass do subsite caso a mesma já exista
- Possibilita a publicação do parecer de fases de avaliação técnica para os proponentes

### Correções
- Corrige erro ao tentar acessar a propriedade CNPJ do agente e o mesmo fro agente individual

## [7.0.4] - 2023-11-14
### Melhorias
- Na lista de inscritos, faz a ordenação da tabela pela nota da avaliação quando for uma avaliação técnic
- Possibilita que um gestor de uma oportunidade envie uma inscrição

### Correções
- Corrige condicionais que exibiam os botões de açoes das avaliações na tela de avaliação
- Corrige erro que impedia uma entidade de ser salva parcialmente

## [7.0.3] - 2023-11-10
- exibe a nota da avaliação técnica para o proponente quando o resultado estiver publicado.

## [7.0.2] - 2023-11-10
- correção para possibilitar a utilização do sistema em sistema de arquivo case insensitive

## [7.0.1] - 2023-11-06
- correção na estilização do footer do FAQ

## [7.0.0] - 2023-11-06
### Melhorias
- Adiciona vinculação de entidade no gerenciamento da oportunidade.
- Atualiza versão do PHP para 8.2
- Atualiza todas as bibliotecas PHP
- Adiciona status na edição das entidades
- Definine forma de alterar o título do modal do componente entity-file
- Adiciona o status 'carregando' enquanto é gerada a impressão da ficha de inscrição
- Atualiza componente avatar e de titulo
- Exibe informação sobre o tamanho máximo do arquivo para upload
- Impede que o número de processos de geração de cache e de jobs ultrapasse o número de processadores disponíveis
- Refatoração na criação dos pcache, processando somente para os usuários envolvidos
- Melhoria de performance na distribuição de inscrições entre os avaliadores

### Correções
- Corrige funcionamento do módulo de recursos
- Faz com que o status seja devolvido no jsonSerialize quando a inscrição estiver em ainda em Rascunho
- Faz com que funcione a exibição do botão preencher formulário na timeline de acompanhamento
- Evita que os userialize façam json_decode sobre valor null no modulo RegistrationFieldTypes
- Possibilita que edite o nome das fases de coleta de dados que nao sejam a primeira fase
- Faz com que o botçao de visualizar lista de inscrições seja exibito em todas as fases de coleta de dados
- Corrige galeria de vídeos, aceitando links do youtube shorts
- Evita que quebre a tela de avaliação quando nao existir avaliação iniciada
- Faz com que seja exibida as as fichas de todas as fases de coleta de dados na single das inscrições
- Corrige nome do botão de enviar o arquivo entity-file
- Remoção do botão do zammad na impressão do formulário de inscrição
- Corrige responsividade do componente entity-actions
- Corrige a distribuição de inscrições entre os avaliadores
- Corrige a configuração manual dos avaliadores de uma inscrição pelos checkboxes na ficha de inscrição

## [6.0.19] - 2023-09-15
- Atualiza componente de mc-title para utilizar tags html nos titulos e ajustar conforme o tamanho
- Ajusta o painel de entidades recentemente editadas
- Faz com que o botão Arquivar fique oculto após a entidade ser arquivada
- Altera o nome do botão publicar das entidade para Salvar e publicar no componente entity-action
- Faz com que o botão Salvar e publicar seja exibido quando a entidade esteja arquvada
- Implementa método isRequestedEntityMine que devolve se o agente é dono ou não da entidade no módulo Entities

## [6.0.18] - 2023-09-14
### Correções
- Corrige componente que lista as inscrições em aberto do usuário no painel que não estava funcionando no Safari
- Insere componente entity-admins na edit da oportunidade para inserir agentes que possam administrar a entidade
- Insere componente entity-admins na single da oportunidade para vizualizar o agentes que podem controlar a entidade

## [6.0.17] - 2023-09-14
### Correções
- Faz com que os usuarios que tenham alguma Role definida entre no processamento de cache
- Evita que o método entityTime se quebre quando nao existir data de abertura ou fechamento de inscrição
- Corrige a verificação de permissão no embedtools no endpoint GET_registrationview para verificar quem pode ver ao invéz de quem tem controle
- Ajusta estilo conforme o figma para a visão do parecerista na inscrição do proponente no campo coletivo

## [6.0.16] - 2023-09-14
### Correções
- Corrige salvamento de campos de formulário qunado não havia opções definidas

## [6.0.15]
### Correções
- Adiciona quebra de linha nas descrições longas das entidades
- Implementa lógica no componente entity-card que mostra textos diferentes em função da data de abertura e fechamento da entidade
- Resolve sobreposição do slot na listagem do painel nas entidades.

## [6.0.14] - 2023-09-05
### Correções
- Verifica se existem termos de uso e privacidade a serem aceitos antes de tentar gerar o hash e salvar no usuário

## [6.0.13] - 2023-09-04
### Correções
- Corrige rota que é carregada no final do processo de importação de formulário
- Corrige shortcuts de rotas que continham id como parâmetro

## [6.0.12] - 2023-09-04
### Correções
- Corrige erro ao executar importação de formulario

## [6.0.11] - 2023-09-01
### Correções
- Correção da exibição dos recursos de acessibilidade na single de espaço
- Corrige a exibição do mapa na single de espaço
- Remove botão 'Ajuda' na página de conta e privacidade
- Resolve erro nos campos de seleção múltipla
- Implementa exibição de campo obrigatório no componente entity-location nos campos Estado e Município
- Cria estilo para definir sequêcias em ordem alfabética nas listas ordenadas no termos de uso e condições
- Faz com que o componente entity-files-list aceite tambem aquivos registrados como unique
- Corrige erro de listagem de arquivos no componente enitity-fiels-list
- Corrige carregamento do Thema padrão para o BaseV2 no Ambiente de desenvolvimento
- Ajusta internacionalização de textos do componente entity-files-list
- Faz com que o componente entity-fields exiba a descrição longa
- Corrige exibição do campo longDescription na edit dos agentes para que sempre seja exibido em modo de edição

### Melhorias
- Cria novos templatehooks dentro do componente main-footer
- Melhora campo de definição de privacidade da localização dos agentes
- Diminui o tamanho das imagens da home para melhorar o tempo de carregamento

## [6.0.10] - 2023-08-29
### Melhorias
- Cria hooks no registrationFieldTypes para cnseguir manipular o retorno método getAgentFields
- Cria hooks no registrationFieldTypes para cnseguir manipular o retorno método getSpaceFields
- Cria hooks no registrationFieldTypes para cnseguir manipular o retorno método saveToEntity
- Cria hooks no registrationFieldTypes para cnseguir manipular o retorno método fetchFromEntity
- Cria hooks no arquivo agent-collective-field-config.php para conseguir injetar e manipular dados do template
- Cria hooks no arquivo agent-collective-field.php para conseguir injetar e manipular dados do template
- Cria hooks no arquivo agent-owner-field-config.php para conseguir injetar e manipular dados do template
- Cria hooks no arquivo agent-owner-field.php para conseguir injetar e manipular dados do template

## [6.0.9] - 2023-08-28
### Correções
- Cria mc-update para atualizar dados legados para a nova estrutura de condicionalidade de campos
- Corrige importação de formularios para interpretar a nova estrutura de condicionalidade de campos

## [5.8.3] - 2023-10-18
### Correções
- Corrige a configuração manual dos avaliadores de uma inscrição pelos checkboxes na ficha de inscrição

## [5.8.1] - 2023-10-18
### Correções
- Corrige a distribuição de inscrições entre os avaliadores

## [5.8.0] - 2023-10-17
### Melhorias
- Impede que o número de processos de geração de cache e de jobs ultrapasse o número de processadores disponíveis
- Refatoração na criação dos pcache, processando somente para os usuários envolvidos
- Melhoria de performance na distribuição de inscrições entre os avaliadores

## [5.7.6] - 2023-09-12
### Melhorias
- Permite que a busca de agentes no gerenciador de usuários faça busca pelo nomeCompleto, nomeSocial, CPF e agentes ainda em rascunho

## [5.7.5] - 2023-08-28
### Correções
- Cria mc-update para atualizar dados legados para a nova estrutura de condicionalidade de campos
- Corrige importação de formularios para interpretar a nova estrutura de condicionalidade de campos

## [6.0.8] - 2023-08-25
- Corrige a altura dos gráficos de linha do módulo de relatorios das oportunidades
- Atualização das bibliotecas PHP para as últimas versões compatíveis com o PHP 7.2

## [5.7.4] - 2023-08-24
### Melhorias
- atualização das bibliotecas PHP para as últimas versões compatíveis com o PHP 7.2

## [5.7.3] - 2023-08-23
### Correções
- Corrige a altura dos gráficos de linha do módulo de relatorios das oportunidades

## [6.0.7] - 2023-08-18
### Correções
- Corrige validação das taxonomias (área de atuação e linguagem) nas págians de edição das entidades
- Corrige erro de carregamento na listagem de oportunidades

## [6.0.6] - 2023-08-17
### Correções
- Aumenta o tempo para o autosave dos campos de configuração das fases das oportunidades para 3 segundos, antes estava em 300 milisegundos
- Faz o autosave dos campos ocorrerem imediatamente após o campo perder o foco
- Corrige comportamento estranho dos seletores de data e hora que aparecia os segundos e depois removia, parecendo piscar o campo

## [6.0.5] - 2023-08-17
### Correções
- Remove build da imagem develop-cli
- Remove propriedade break-all do v-2 nos componentes de texto
- Corrige a exibição do entity-card no carrosel na versão desktop
- Corrige a exibição dos titulos nos componentes da home que utilizam o carrosel
- Corrige a versão mobile dos componentes que utilizam carrosel e entity-card

## [6.0.4] - 2023-08-16
### Correções
- Corrige bug no entity-card na listagem de oportunidades
- Corrige fluxo de salvar e enviar a inscrição criando botões de salvar e sair e salvar

## [6.0.3] - 2023-08-16
### Correções
- Corrige bug no entity-card na listagem de oportunidades
- Corrige fluxo de salvar e enviar a inscrição criando botões de salvar e sair e salvar

## [6.0.2] - 2023-08-15
### Correções
- Corrige problema no módulo de suporte que não salva a inscrição mesmo com permissão para alterar o campo
- Corrige bug no carregamento dos campos que devem ser exibidos para o agente de support

### Melhorias
- Melhora nome do arquivo do sistema de lock de requisições
- Implementa hooks para manipular o resultado do Opportunity::registrationFieldConfiguration e Opportunity::registrationFileConfiguration

## [6.0.1] - 2023-08-11
- Correção no posicionamento do logo quando este é apenas uma imagem sem label
- Melhoria na busca por palavra-chave na gestão de usuário, retornando por documento, nome social e nome completo

## [6.0.0] - 2023-08-11
### Modernização da interface
- Construção de nova base de código para o desenvolvimento dos componentes do frontend, construido em cima do Vue 3
- Redesenho e implementação de:
  - Nova home do sistema, destacando as oportunidades abertas no momento e as entidades com selos certificadores
  - Novas páginas de busca de agentes, espaços, projetos, eventos e oportunidades
  - Novo painel do usuário
  - Novas páginas de agentes, espaços, projetos, eventos e oportunidades
  - Novas páginas de edição de agentes, espaços, projetos e eventos
  - Novo fluxo para a gestão de oportunidades
  - Novo fluxo para avaliação de inscrições
  - Novo fluxo inscrição e acompanhamento da inscrição em oportunidades
  - Novo fluxo para suporte a inscritos nas oportunidades

### Gestão de usuários
- Nova seção de gestão de usuários no painel
- Gestão de papeis de usuário possibilitando a criação de novos perfis com níveis de acesso customizados, além dos 4 pré-definidos.

### Modificações na API
- API de busca de inscrições
- Nas APIs de busca, adiciona a possibilidade de seleção de arquivos, mata lists, agentes relacionados, relações de agentes, selos e permissões do usuário autenticado

## [5.7.1] - 2023-07-21
### Correções
- Ajusta CSS do sidebar direito para evitar que o header sobrescreva os conteúdos dos editbox

## [5.7.1] - 2023-07-21
### Correções
- Ajusta CSS do sidebar direito para evitar que o header sobrescreva os conteúdos dos editbox

## [5.7.0] - 2023-07-13
### Novas Funcionalidades
- Implementa novo método de avaliação EvaluationMethodQualification
- Implementa opção para condicionar campos do tipo a nexos

### Melhorias
- Ajusta definição de cores na listagem de avaliações na tela do avaliador nos métodos simples e documental
- Ajusta estrutura de condicionalidade de campo criando colunas específicas na tabela registration_field_configuration
- Não obriga mais um campos ser obrigatorio para ser condicionado a outro campo

## [5.6.21] - 2023-07-13
### Melhorias
- Faz refatorações para que o módulo de relatório busque campo da fase em questão e tambem fases anteriores
- Aplica novos filtros no módulo de relatórios
- Remove dados mínimos exigidos para geração de grafico no módulo de relatórios
- Ajusta posicionamento do filtro na tela do módulo de relatorios, deixando facil interpretar quais gráficos serão afetados com o filtro

## [5.6.20] - 2023-06-06
### Melhorias
- define o tempo de duração das sessões para 2 horas, por padrão
- possibilidade de configurar o tempo de duração das sessões pela variável de ambiente `SESSION_TIMEOUT`

## [5.6.19] - 2023-05-25
### Correções
- Cria pasta DoctrineProxies durante o build, corrindo redeploy da aplicação que estava quebrado por falta da pasta

## [5.6.18] - 2023-05-25
### Correções
- Melhorias na visualização das telas com tabelas de inscrições em dispositivos mobile

## [5.6.17] - 2023-05-18
### Correções
- Ajusta para que em oportunidades multifases, o preview do formulario das fases posteriores exibam as categorias evitando que os campos condicionados fiquem ocultos

## [5.6.16] - 2023-05-17
### Correções
- Corrige formulário de inscrição das fases, ocultando a seleção das categorias e dos agentes relacionados

### Melhorias
- Atualiza o Node.js para a versão 14
- Reestruturação dos arquivos Dockerfile para o processo de build aproveitar melhor os caches

## [5.6.15] - 2023-05-12
### Correções
- Corrige módulo de deníncia e contato para usar o nome do dono da entidade ao invez do usuário logado

## [5.6.14] - 2023-05-12
### Correções
- remove botões de adicionar subespaço e de adicionar subagente das páginas single e edit de agente e projeto, pois levavam para uma página que não existe mais

## [5.6.13] - 2023-05-12
### Correções
- corrige configuração de vinculação de espaço relacionado na configuração do formulário de inscrição em oportunidades

### Melhorias
- adiciona MailHog no ambiente de desenvolvimento para teste dos envios

## [5.6.17] - 2023-05-18
### Correções
- Ajusta para que em oportunidades multifases, o preview do formulario das fases posteriores exibam as categorias evitando que os campos condicionados fiquem ocultos

## [5.6.16] - 2023-05-17
### Correções
- Corrige formulário de inscrição das fases, ocultando a seleção das categorias e dos agentes relacionados

### Melhorias
- Atualiza o Node.js para a versão 14
- Reestruturação dos arquivos Dockerfile para o processo de build aproveitar melhor os caches

## [5.6.15] - 2023-05-12
### Correções
- Corrige módulo de deníncia e contato para usar o nome do dono da entidade ao invez do usuário logado

## [5.6.14] - 2023-05-12
### Correções
- remove botões de adicionar subespaço e de adicionar subagente das páginas single e edit de agente e projeto, pois levavam para uma página que não existe mais

## [5.6.13] - 2023-05-12
### Correções
- corrige configuração de vinculação de espaço relacionado na configuração do formulário de inscrição em oportunidades

## [5.6.12] - 2023-04-17
### Correções
- corrige erro de js que estava quebrando a edição de oportuidades em algumas situações

## [5.6.11] - 2023-04-17
### Melhorias
- garante que os CPFs e CNPJs sejam exibidos e salvos formatados (XXX.XXX.XXX-XX e XX.XXX.XXX/YYYY-ZZ)
- unserialize nos metadados CPF e CNPJ que retorna do campo documento caso não esteja preenchido

## [5.6.10] - 2023-04-17
### Melhorias
- refatoração do db-update que popula os metadados dos documentos para rodar mais rapidamente

## [5.6.9] - 2023-04-17
### Melhorias
- melhora performance do endpoint que retorna avaliações
- melhora performance da criação dos caches de permissão das oportunidades e inscrições

## [5.6.8] - 2023-04-17
### Melhorias
- Faz com que sidebar direito, fique com scroll do campo dowloads sem max-higth no modo de edição da oportunidade

## [5.6.7] - 2023-04-06
### Correção
- Ajusta erro de carregamento dos campos liberados para os avaliadores em oportunidades multifases

## [5.6.6] - 2023-03-31
### Correção
- Evita que ao exportar a planila de inscritos se quebre quando a politicas afirmativas esta ativa e nao existe rule configurada
- Corrige erro ao salvar metadado que define se as politicas afirmativas estão ativas ou não
- Corrige front-end para que quando a politica afirmativa esteja ativa, o box de configuração permaneça aberto

## [5.6.5] - 2023-03-28
### Melhorias
- Adiciona botão para fazer a validação de erros da inscrição no formulario de inscrição

### Correção
- Redefine método saveRegistration para apenas salvar a inscrição e não computar erros do formulário
- Ajusta o scroll para que quando existir error no formulário ele pare corretamente sobre o elemento
- Ajusta método sendRegistration para ele só fazer a validação de erros após salvar a inscrição
- Limpa mensagem de erro do anexo após o envio de arquivos

## [5.6.4] - 2023-03-27
### Correção
- Na tela do avaliador, corrige o avanço automático das avaliações ao finalizar o processo em uma determinada inscrição

## [5.6.3] - 2023-03-24
### Melhorias
- Passa processo de passar dados do metadado documento para o metadados CPF ou CNPJ do db-update para o mc-update para melhorar performace

## [5.6.2] - 2023-03-14
### Correções
- Corrige filtro de avaliações na tela do avaliador

## [5.6.1] - 2023-03-10
### Correções
- Evita que ao importar inscrições entre fases, não seja disparado e-mail de notificação de envio da inscrição

## [5.6.0] - 2023-03-09
### Novas Funcionalidade
- No formulário de inscrição, exibe os erros de preenchimento no final da página para facilitar identificação dos campos com erros
- Impede que usuários comuns criem novos agentes individuais

### Melhorias
- Coloca scroll na modal de criação rapida de entidades
- Remove botões de criação de entidades da home
- Define forma de bloquear acesso a áreas que requer autenticação se os dados obrigatórios do agente não estão preenchidos
- Garante que todo agente principal seja criado como agente individual
- Faz com que somente administradores possam alterar o tipo do agente
- Remove opção de troca de perfil principal para evitar que sejam atribuídos perfis do tipo coletivo como agente principal para atender LGPD

### Correções
- Evita que o modal de criação rápida de entidades seja acessado quando o usuários não estiver autenticado
- Faz com que Job SendMailNotification retorne o status do disparo de e-mail para concluir o processo do Job e evitar erros

## [5.5.23] - 2023-04-17
### Melhorias
- melhora performance do endpoint que retorna avaliações
- melhora performance da criação dos caches de permissão das oportunidades e inscrições

## [5.5.15] - 2023-03-06
### Correções
- Ajusta verificação que evita que quebre quando não existe dados do lockedFields

## [5.5.14] - 2023-03-06
### Correções
- Evita que ao importar inscrições entre fases, não seja disparado e-mail de notificação da criação da inscrição
- Evita que quebre quando não existe dados do lockedFields

## [5.5.13] - 2023-02-24
### Correções
- Verifica se a taxonomia função existe antes de utilizar seus atributos

## [5.5.12] - 2023-02-17
### Correções
- Faz correção do bloqueio dos campos atravéz dos selos, caso seja bloqueado campos do tipo location

## [5.5.11] - 2023-02-16
### Melhorias
- Melhora performance da criação de revisões de agentes com muitas propriedades

## [5.5.10] - 2023-02-10
### Correções
- Corrige erro da acentuação no upload de arquivos

## [5.5.9] - 2023-02-09
### Melhorias
- Cria template de e-mail para enviar certificado de solicitação de recurso ao proponente

## [5.5.8] - 2023-02-06
### Melhorias
- Cria hooks que possibilitam manipular sidebar direito na ficha de inscrição
- Cria novo template de e-mail para o recurso usando padrão header+footer+imagem

### Correções
- seta como vazio campo escolaridade do agent caso esteja com valor não informado
- Corrige função append do ajaxUpload para entender quando o registro do grupo do arquivo for para um único arquivo

## [5.5.7] - 2023-01-26
### Correções
- Corrige jsonSerialize da registration para quando a ficha é acessada por um gestor da oportunidade o mesmo poça ter acesso aos campos sem necessidade de liberação na permissão dos avaliadores

## [5.5.6] - 2023-01-18
### Correções
- bugfix registration_field_configuratios ao passar um campo tipo @ para um campo normal

## [5.5.5] - 2023-01-09
### Correções
- Evita que autosave execute na ficha de inscrição após a mesma estar enviada
- Corrige erros de carregamento do thumbnail do avatar nos templates referente ao agente caso nao encontre o avatar
- Corrige problema de duplicidade ao processar a planilha de importação de eventos

## [5.5.4] - 2022-12-30
### Correções
- corrige validação de CNPJ e CPF após criação dos novos metadados

## [5.5.3] - 2022-12-28
### Correções
- corrige redirecionamento após criação de apps

## [5.5.2] - 2022-12-27
### Correções
- Corrige validação e definição de campos nulos
- Formulário de inscrição envia valores falsos não nulos
- Validação de campos numéricos obrigatórios vazios

## [5.5.1] - 2022-12-23
### Correções
- Cria db-update para setar campos de CPF e CNP nos agentes com base no dados do campo documento

## [5.5.0] - 2022-12-22
### Correções
- Remove definição da configuração availableAgentFields no Module registrationFieldTypes
- Corrige carregamento dos campos @ na tela de configuração de campo garantindo que todos ja tenham sido registrados
- Corrige erro na tela do certificado que impedia a exibição ao tentar verificar a expiração do selo

### Melhorias
- atualiza o updateTimestamp da entidade quando modifica um metadado
- opção de bloqueio de campos das entidades seladas
- Cria hooks no modulo sendMailNotification
- Possibilita que seja possivel controlar disparo de e-mails de criação e aprovação no modulo sendMailNotification

### Novas Funcionalidade
- Bloqueio dos campos através dos selos
- Adciona novos campos para o cadastro de agente individual:
  - Nome social
  - Escolaridade
  - Pessoa com deficiência
  - Comunidades tradicionais
  - CNPJ (MEI)
  - Pessoa idosa

## [5.4.10] - 2023-04-17
### Melhorias
- melhora performance do endpoint que retorna avaliações
- melhora performance da criação dos caches de permissão das oportunidades e inscrições

## [5.4.7] - 2023-02-16
- melhora performance da criação de revisões de agentes com muitas propriedades

## [5.4.6] - 2023-01-26
### Correções
- Corrige jsonSerialize da registration para quando a ficha é acessada por um gestor da oportunidade o mesmo poça ter acesso aos campos sem necessidade de liberação na permissão dos avaliadores

## [5.4.5] - 2023-01-09
### Correções
- Evita que autosave execute na ficha de inscrição após a mesma estar enviada
- Corrige erros de carregamento do thumbnail do avatar nos templates referente ao agente caso nao encontre o avatar
- Corrige problema de duplicidade ao processar a planilha de importação de eventos

## [5.4.4] - 2022-12-28
- Corrige redirecionamento após criação de App

## [5.4.3] - 2022-12-27
### Correções
- Corrige validação e definição de campos nulos
- Formulário de inscrição envia valores falsos não nulos
- Validação de campos numéricos obrigatórios vazios

## [5.4.2] - 2022-12-20
### Correções
- Evita que ao processar a planilha do importador de eventos, caia em timeout

## [5.4.1] - 2022-12-19
### Correções
- Corrige importador de enventos interpretanto Avatar, Banner e Galeria como campos obrigatórios

## [5.4.0] - 2022-12-14
### Correções
- Atualiza updateTimestamp das entidades quando modificado um metadado

### Novas Funcionalidade
- Importação de eventos por planilha

## [5.3.43] - 2023-04-17
### Melhorias
- melhora performance do endpoint que retorna avaliações
- melhora performance da criação dos caches de permissão das oportunidades e inscrições

## [5.3.42] - 2023-02-16
- melhora performance da criação de revisões de agentes com muitas propriedades

## [5.3.41] - 2023-01-26
### Correções
- Corrige jsonSerialize da registration para quando a ficha é acessada por um gestor da oportunidade o mesmo poça ter acesso aos campos sem necessidade de liberação na permissão dos avaliadores

## [5.3.39] - 2022-12-27
### Correções
- Corrige validação e definição de campos nulos
- Formulário de inscrição envia valores falsos não nulos
- Validação de campos numéricos obrigatórios vazios

## [5.3.38] - 2022-11-30
### Correções
- Corrige verificação de criação das taxnomias

## [5.3.37] - 2022-11-18
### Correções
- corrige definição de valor default para os metadados

## [feature/BaseV2]
### Novas funcionalidades
- Cria coluna que registra data e horário de publicação automática dos resultados de uma oportunidade
- Possibilidade de selecionar files pelo parâmetro @select da api (#1994)
- Possibilidade de selecionar metalists pelo parâmetro @select da api (#2000)
- Possibilidade de selecionar agentes relacionados (relatedAgents) e relações de agentes (agentRelations) pelo parâmetro @select da api (#1999)
- Possibilidade de selecionar as permissões do usuário autenticado (currentUserPermissions) pelo parâmetro @select da api (#2001)
- Possibilidade de selecionar tudo e mais um pouco (@select=\*,agentRelations)
- Possibilidade de filtrar agentes e espaço utilizando um delimitador de latitude e longitude (\_geoLocation=GEOBOUNDING([lng1,lat1],[lng2,lat2]))

### Quebra de compatibilidade
- Não é mais possível selecionar entidades reacionadas utilizando várias vezes o nome da entidade (ex: `@select=owner.id,owner.name`). Deve-se substituir por `@select=owner.{id,name}`

## [5.3.36] - 2022-11-16
### Correções
- typo no módulo Notifications

### Melhorias
- Cria novos campos no cadastro do agente

## [5.3.35] - 2022-11-16
### Correções
- Corrige erro ao gerar thumbnails do avatar

## [5.3.34] - 2022-11-10
### Correções
- Corrige erro ao enviar inscrições

## [5.3.33] - 2022-11-10
### Correções
- Corrige problema de não salvar a inscrição quando existe campos obrigatórios não preenchidos na ficha

## [5.3.32] - 2022-10-21
### Melhorias
- Cria módulo para importação de eventos atrvéz de planilha CSV

### Correções
- Aplica correções nos layouts de e-mails no novo módulo de disparo de notificações

## [5.3.31] - 2022-10-18
### Melhorias
- Cria módulo para para disparos de e-mails gerais no mapas culturais

## [5.3.30] - 2022-10-6
### Correções
- Instala LIB league/csv

## [5.3.29] - 2022-10-5
### Correções
- Corrige erro que permite o agente excluir um selo associado a ele

## [5.3.28] - 2022-09-13
### Correções
- Corrige db-update que faz a correção de eros nas inscrições entre fases
- Faz com que os fields sejam registrados recursivamente ao reconsolidar as avaliações

## [5.3.27] - 2022-09-09
### Correções
- Corrige busca recursiva dos fields nos casos de oportunidades multifases

## [5.3.26] - 2022-08-19
### Melhorias
- Cria dp-update que define permissão em todos os campos nas permissões dos avaliadores para oportunidades legadas

## [5.3.25] - 2022-08-16
### Correções
- Corrige objeto Module para a chamada do método getChartsColors
- Corrige exportação do .csv quando existe campos de endereço do agente na inscrição
- Corrige busca de endereço agente por cep na inscrição

## [5.3.24] - 2022-08-12
### Correções
- Ajusta permissão dos avaliadores para nao quebrar quando o formulário estiver sem campos

## [5.3.23] - 2022-08-01
### Correções
- Faz com que o método dict, retorne o valor ao invez de imprimir
- Garante que a pasta SaaS seja sempre criada com a permissão correta
- Faz com que o método dict, retorne o valor ao invez de imprimir no arquivo space.php

## [5.3.22] - 2022-07-26
### Correções
- Corrige redirecionamento do subsite após edição e criação
- Garante que ao acessar a single do subsite esteja em modo de edição

## [5.3.21] - 2022-07-25
- Ajusta local de tipagem para array da variavel $\_field_val
- Ajusta entripoint para setar permissão correta na pasta DoctrineProxies

## [5.3.20] - 2022-07-21
### Correções
- Remove chamadas de função iniexistente

## [5.3.19] - 2022-07-12
### Correções
- Corrige erro na contagem de avaliações

## [5.3.18] - 2022-06-23
- Revisa condicionais para exibir campos das politicas afirmatrivas para o avaliador e na planilha de inscritos

## [5.3.17] - 2022-06-10
- Remove atualização dos metadados dos campos @ do dp-update e passa para o mc-updates

## [5.3.16] - 2022-06-10
- Cria termo de autorização de uso de imagem padrão

## [5.3.15] - 2022-06-10
### Correções
- Garante que fique visivel campo do projeto para o proponente e o gestor, independente se existe liberação para o avaliador ou não no sistema de permissão dos avaliadores
- cria db-update que pega os dados relacionados a ficha e salva nos metadados
- Corrige erro que nao deixa exibir campo permitido ao avaliador, caso a categoria nao esteja liberada
- Ajusta telas de edição e visualização do cartão de visitas do agente para exibição da label dados pessoais somente se existir dados ou se estiver em modo de edição

## [5.3.14] - 2022-06-07
### Correções
- Evita criação duplicada de metadados

### Melhorias
- Novos hooks

## [5.3.13] - 2022-06-07
### Correções
- Melhora configuração do recapcha no módulo CompliantSuggestion
- Corrige texto das politicas afirmativas da planilha de inscritos que estava escrito errado
- Correção do cartão das entidades no campo descrição curta.
- Aplica o ajuste na de estilo tabela de critérios de avaliações de forma que nao afete outros inputs
- Impede que o proponente envie inscrições que estão em fases excluídas
- Melhora texto do toltip do botão enviar avaliações
- Impede que as avaliações sejam enviadas antes do prazo final da fase
- Evita que o nome do agente e categoria da inscrição seja exibida na listagem de inscrições a serem avaliadas na tela do avaliador caso não tenha permissão para visualizar
- Faz com que nas politicas afirmativas que a inscrição se enquandar, caso seja um campo multiseleção salve somente o campo correto e não todos
- Corrige erro de nao deixar associar espaço na tela de edição da inscrição
- Corrige erro na política afirmativa que fazia o botão de adicionar administradores nao aparecesse na tela de edição da oportunidade

### Melhorias
- Trunca em 80 caractéres o tamanho do título do campo ao exibir no select de configuração das políticas afirmativa
- Ajusta classe do ID do campo na listagem de campos para liberação para o avaliador padronizando com a configuração do formulário
- Evita que necessite do número da residência para que se resolva uma geolocalização
- Ajusta tabela dos crtérios de avaliação para que nao quebre a estilização com mudanças de resolução
- Adiciona método para poder filtrar campo na sessão de permissão dos avaliadores
- Verifica se o arquivo Module.php esta presente antes de setar na lista de módulos ativos

## [5.3.12] - 2022-06-02
- Corrige erro ao salvar campo @ quando os mesmos já retornam preenchidos com dados do agente

## [5.3.11] - 2022-05-25
### Correções
- Define chave ENV para configurar chaves do recaptcha google no módulo CompliantSuggestion

## [5.3.10] - 2022-05-24
### Correções
- Aplica reverse na máscara do campo caso o mesmo tenha aclasse js-mask-currency

## [5.3.9] - 2022-05-23
### Correções
- Corrige erro na abertura da tag php

## [5.3.8] - 2022-05-23
### Melhorias
- Cria campo no agente chamado Agente agente itinerante

## [5.3.7] - 2022-05-23
### Correções
- Ajuste nas fontes dos cartões das entidades
- Ajuste dos itens faltantes do cartão das entidades
- Ajuste da posição da tag
- Corrige css do select que define o tipo de um espaço
- Utiliza função mb_strlen para contar os caractéres da descrição curta, levando em conta que podem existir caracteres multibyte

### Melhorias
- Limita acesso ao botão de download da planila de agentes a administradores
- Informa numero de caracteres preenchidos na descrição curta do agente
- Ajusta limite de caractéres da descrição curta em todas as entidades
- Na listagem de eventos, faz com que filtro seja efetuado por padrão de 1 anos apartir da data atual
- No endpoint apiQueryByLocation, seta que o período de eventos pesquisados sejam de 1 anos apartir da data atual
- Quando o agente é redirecionado para a tela de edição por nao ter os dados mínimos preenchidos, eexibe opção de sair "Deslogar"
- Faz com que o filtro de eventos na gestão de usuários busque todos os eventos independente de existir espaço ou ocorrencias

## [5.3.6] - 2022-05-23
- Corrige erro que nao deixava exibir campos condicionados a outros nas configurações das politicas afirmativas

## [5.3.5] - 2022-05-19
## Correções

- Reconsolida a avaliação da inscrição caso em fases posteriores exista avaliação técnica com políticas afirmativas aplicadas
- Na planilha de inscritos, corrige exibição dos valores de politicas afirmativas atribídas a inscrição

## [5.3.4] - 2022-05-18
## Correções

- Altera o texto das politicas afirmativas no botão de utilização e correção do bug do ckeckbox

## [5.3.3] - 2022-05-17
### Correções
- corrige validação de metadaos únicos na criação de entidades

## [5.2.13] - 2022-06-07
### Correções
- evita criação duplicada de metadados
-

### Melhorias
- Novos hooks

## [5.2.12] - 2022-05-17
### Correções
- corrige validação de metadaos únicos na criação de entidades

## [5.3.2] - 2022-05-13
### Correções
- Corrige listagem de campos das fases anteriores que ficavam vazios em algumas situações

### Melhorias
- Libera avaliações antes do término das inscrições

## [5.2.11] - 2022-05-13
### Correções
- Corrige listagem de campos das fases anteriores que ficavam vazios em algumas situações

### Melhorias
- Libera avaliações antes do término das inscrições

## [5.3.1] - 2022-05-09
### Melhorias
- Altera mensagem das inscrições enviadas

## [5.3.0] - 2022-05-09
### Novas funcionalidades
- Implementa sistemas de permissão para os avaliadores
- Implementa calculo sobre políticas afirmativas nas avaliações técnicas
- Novo tipo de saída da api em tabela de texto: @type=texttable

## [5.2.10] - 2022-05-06
### Melhorias
- Após a inscrição ser enviada, pega os dados dos @campo diretamente do metadado e não mais do agente

## [5.2.9] - 2022-05-03
### Correções
- Corrige atualização de geo localização ao se atualizar endereço do agente

### Melhorias
- Revisão dos scripts e arquivos de configuração para ambiente de desenvolvimento
- Deixa o cadastro do agente em conformidade com a LGPD
- Implementa checagem do tamanho da string da descrição curta do agente no back-end para garantir que se tenha 400 caracteres

## [5.2.9]
### Correções
- Corrige a inserção de links nos selos e tela de edição de selos

## [5.2.8]
### Correções
- evita warnings em escripts que rodam na cli

## [5.2.7] - 2022-04-25
- Adiciona possibilidade para a não inclusão do hash nos assets publicados

### Correções
- Corrige a página de visualização do selo aplicado nas entidades

## [5.2.5] - 2022-04-25
- Corrige nomes dos arquivos dos assets publicados

## [5.2.4] - 2022-04-25
- Adição de hooks na tela de gestão de usuários

## [5.2.3] - 2022-04-18
- Remove chamada do método requireAuthentication desnecessário no template part info-admin

## [5.2.2] - 2022-04-14
### Correções
- Remove chamada do parent::\_\_construct() do controlador

## [5.2.1] - 2022-04-14
- Deixa as configuações do modulo LGPD por default vazia para evitar redirecionamento sem configurações de termos

## [5.2.0] - 2022-04-14
### Novas funcionalidades
- Novo módulo LGPD com redirecionamento para aceitação dos termos de uso e politica de privacidade, se o usuário ainda não tiver aceito ou sempre que houver modificação nos textos dos termos

### Melhorias
- Novo formato de changelog
- Refatoração no trait MagicCaller para disparar exceção quando não existe o método, além de hook para criação de novos métodos (hook `Class::newMethod`)
- API agora executa o unserialize dos metadados

### Correções
- altera identidade do usuário que executa os scripts de jobs e recriação de pcache pendente
- corrige várias chamadas para métodos inexistentes, que não davam erro por conta do trait MagicCaller

# [5.1.55] - 2022-03-25

### Correções
- Corrige o filtro por avaliador no endpoint findEvaluations
- Adiciona na API a possibilidade de filtrar pela permissão de outros usuários (@permissionsUser)

# [5.1.54] - 2022-03-24

### Correções
- Corrige filtro por categoria na aba de avaliações na tela do avaliador

# [5.1.53] - 2022-03-23

### Correções
- Corrige filtro de categorias no endpoint findEvaluation
- Seta valor padrão como desabilitado no plugin ProfileCompletion

## [5.1.52] - 2022-03-22
### Correções
- Desabilita chamada automárica para api/notification/find para evitar sobrecarga no servidor

## [5.1.51] - 2022-03-07
### Correção
- Corrige mascara campo de moeda
- Remove chamada de método desnecessário no módulo de relatŕorios

### Melhorias
- Insere hook para controlar exibição do botão de download de planilhas nas telas das entidades

## [5.1.50] - 2022-02-25
### Correção
- Corrige verificação de obrigatório nos campos que estão condicionados a outros campos do formulário #1928
- Aplica máscara de moeda no campo, independentemente do mesmo iniciar oculto ou não no carregamento do formulário #1931

## [5.1.49] - 2022-02-21
### Correção
- Ajusta exportação da planilha de inscritos, para que leve em consideração oportunidades multi-fases

## [5.1.48] - 2022-02-17
### Correção
- Aplica redução no nome do campo para evitar problemas na rename do arquivo de anexo no processo de upload Ref.: #1929

## [5.1.47] - 2022-02-03
### Correção
- Remove recriação de cache da oportunidade quando se envia um inscrição
- Remove lixos hashKey gerados pelo angularjs na tabela registration_meta

## [5.1.46] - 2022-02-02
### Correção
- Corrige bug na troca de agente responsável na fiche de inscrição

## [5.1.45] - 2022-01-31
### Correção
- Impede que campos obrigatórios sejam enviados com essas sujeiras e interpretados como valores verdadeiros

> > > > > > > develop

## [5.1.44] - 2022-01-24
### Correção
- Corrige erro no endpoint findEvaluation quando não existe avaliadores cadastrados na oportunidade #1874
- Evita que quem tenha permissão de edição na inscrição, veja o formulário de enviar prestação de contas #1871
- Remove o status todas da lista de status da listagem de inscrições #1868
- Possibilita inserir opções de seleção nos campos de seleção única quando o campo é do tipo @campo_agente_responsável ou @campo_agente_coletivo #1865
- Correção no texto do filtro de status no módulo de relatórios #1862
- Adiciona o status pendente na listagem de status permitido no botão de aplicar avaliações #1782

## [5.1.43] - 2022-01-19
### Correção
- Corrige erro de divisão por zero no módulo de relatórios

## [5.1.42] - 2022-01-14
### Melhorias
- Insere opções para cadastros das redes sociais Linkedin, Spotify, YouTube e pinterest nas entidades

## [5.1.41] - 2022-01-13
### Melhorias
- Remove opção de inserir link da rede social google+ do perfil do agente

## [5.1.40] - 2021-12-14
### Melhorias
- Faz com que perfis admins tenham acesso a aba de suporte
- Insere o campo função dentro do campo de listagem de pessoas (refs #1881)
- Após o envio das avaliações, não exibe mais o formulário de avaliação para os avaliadores (refs: #1876)

### Correções
- Corrige a lista de inscrições do formulário de avaliação das fases (refs: #1875)
- Evita possibilidade de conflito de nome de arquivo nos assets publicados em modo de desenvolvimento adicionando um hash do caminho completo do arquivo no nome do arquivo publicado

## [5.1.39] - 2021-11-22
### Melhorias
- Cria configuração default para as chaves mailer.bbc e mailer.replyto e possibilita setar por variáveis de ambiente

## [5.1.38] - 2021-11-22
### Correções
- Checa se metadado accountabilityPhase existe antes de exibir inscrições de prestação de contas no painel de controle
- Altera forma de atuação do autosave das avaliações para evitar que registre avaliações dublicadas

### Novas LIB's php
- Instala lib spreadsheet para geração de planilhas

### Melhorias
- Melhora função createMailMessage para ser capaz de interpetrar mailer.bcc e mailer.replyTo

## [5.1.37] - 2021-11-16
### Correções
- Ajusta autosave das avaliações para evitar requisições duplicadas ao finalizar a avaliação

## [5.1.36] - 2021-11-10
### Correções
- Ajusta momento de chamada do metodo includeGeocodingAssets

## [5.1.35] - 2021-11-10
### Correções
- remove resquício do LocationPatch

## [5.1.34] - 2021-11-10
### Correções
- remove resquício do LocationPatch

## [5.1.33] - 2021-11-09
### Correções
- Corrige erro ao enviar e salvar a prestação de contas

### Melhorias
- remove location patch do RegistrationFieldTypes e move código para um plugin independetnte

## [5.1.32] - 2021-11-08
### Melhorias
- Melhora filtro para pesquisar agente pelo nome na tela de avaliação

## [5.1.31] - 2021-11-05
### Melhorias
- Ajusta estilo para adaptar área de atuação e linguanes na nova posição

## [5.1.30] - 2021-11-04
### Melhorias
- Altera posição do campo área de atuações nas telas de agentes e espaços e linguagem nas telas de ventos para melhorar visualização no mobile

## [5.1.29] - 2021-10-26
### Melhorias
- Verifica se a caixa de atribuição de condicional esta marcada para que evite o campo obrigatório seja enviado sem dados

## [5.1.28] - 2021-10-22
### Melhorias
- Limpa dados dos inputs e selects quando desmarca checkbox que define as condicionais dos campos evitando que os campos obrigatórios sejam enviados vazios

### Correções
- corrige erro fatal no módulo de prestação de contas
- Ajusta exibição de inscrições no painel de gerênciamento de usuários Ref.: #1852

## [5.1.27] - 2021-10-19
### Melhorias
- log dos template hooks em comentários html quando a aplicação está em modo de desenvolvimento

## [5.1.26] - 2021-10-18
### Melhorias
- coloca o template part da seleção de espaços para dentro do controller de oportunidade
- refatora seleção de agentes e espaço na ficha de inscrição para ficarem dentro do controller de inscrição
- melhoria no feedback de erro no formulário de inscrição

### Correções
- Escapa valores do enum na procedure de exclusão de órfãos
- Corrige mensagem de erro do botão enviar inscrição
- Corrige exibição de erros dos campos de categoria e de agentes relacionados na ficha de inscrição
- corrige botão de salvar ficha de inscrição

## [5.1.25] - 2021-10-15
### Melhorias
- refatora autosave das entiades para salvar após 60 segundos da última modificação
- evita o enfileiramento desnecessário de objetos na fila de reprocessamento de cache
- configuração do timeout para salvamento atomático de inscrições

## [5.1.24] - 2021-10-08
### Correções
- Corrige status das inscrições nas fichas das fases

## [5.1.23] - 2021-10-07
### Melhorias
- Faz com que os perfis admin, tenham sempre o link de suporte na ficha de inscrição

## [5.1.22] - 2021-09-23
### Melhorias
- Insere redirecionamento no final do endpoint de reconsolidação de avaliação

## [5.1.19] - 2021-09-13
### Correções
- corrige validação de metadados com serialize definido

### Melhorias
- Cria hook para tratamentos após a troca de status de uma inscrição

## [5.1.18] - 2021-09-09
### Melhorias
- Faz com que um agente que é avaliador tambem possa ser um agente de suporte

## [5.1.17] - 2021-09-03
### Correções
- Corrige erro ao rodar pcache_pending

## [5.1.13] - 2021-08-25
### Correções
- Remove duplicidade da informação required nos campos de telefone e data
- Faz correção no sufixo dos hooks "reports-footer e home-searsh-form" nos arquivos opportunity-reports.php e home-search.php
- Corrige merge dos campos em oportunidades multi-fases

### Melhorias
- Formata cambos do tipo checkbox, para que sejam exibidos de forma mais organizada no formulário
- Padroniza texto de "Campos obrigatório" nos campos formulários

## [5.0.0] - 2021-03-31
### Funcionalidades
#### Novas funcionalidades
- Modais para criação de entidades com os campos obrigatórios (refs: culturagovbr/mapasculturais#148)
- Remoção de conta do usuário com possibilidade de transferência das entidades para outro usuário (refs: culturagovbr/mapasculturais#213)
- Privacidade dos arquivos de acordo com o status da entidade dona do arquivo
- Avaliador pode acompanhar, em seu painel admin, editais que possuem mais de uma fase
- Concessão de permissões por meio de procurações
- API para confirmar presença e interesse em eventos
- No painel dos administradores, adiciona nova aba para exibir todos os selos que ele tem permissão de editar
- Painel de gestão de usuários
  - Admins podem alterar email e password de agentes pelo painel de controle (refs #1490)
- Painel de gestão de administradores
- Habilitação de login e cadastros por dispositivos móveis
- Novos endpoints para validação de campos e de entidades, sem a necessidade de mandar salvar a entidade (`/{entity}/validateProperties` e `/{entity}/validateEntity`)
- Adiciona termos Artes Circenses, Ópera e Patrimônio Cultural à lista de áreas de atuação
- Adiciona configuração para imagem de compartilhamento dos subsites
- Novas opções de gênero

#### Melhorias
- Atualização das bibliotecas PHP para as versões mais novas compatíveis com o Mapas Culturais (por conta disto deixa de suportar PHP versão < 7.2)
- Impede que os selos certificadores sejam excluídos
- Melhoria de performance na listagem de avaliações
- Adiciona recaptcha no form de denúncia e de contato
- Melhorias na interface para dispositívos móveis
- Busca por cpf na busca geral de agentes e na página de gestão de usuários
- Aumenta o limite de caracteres das descrições curtas para 2000 (refs: #1529)
- Mensagem de alerta ao excluir entidades
- Adiciona link no número da incrição para o API output type HTML
- Adiciona o texto de observação do avaliador na visualização de avaliações simples

#### Melhorias nas oportunidades
- Implementado campos de oportunidade com obrigatoriedade condicionada ao valor de outro campo (refs #1501)
- Na configuração dos campos das oportunidades, adiciona filtro por categoria para exibir somente os campos da categoria selecionada
- Botão para aplicar as avaliações às inscrições das oportunidades com método de avaliação simplificada e documental
- Possibilidade de vinculação de espaço à ficha de inscrição de oportunidades
- Substitui os campos x-editable por inputs normais nos formulários de oportunidades (refs #1471)
- Melhora mensagens de erro dos campos das oportunidades (refs: #1478)
- No painel de controle > Minhas Oportunidades > Aba Concedidas, permite o usuario ver as oportundades que estao em rascunho que ele administra
- Proprietário da oportunidade pode devolver uma avaliação já enviada para que o avaliador realize a revisão/alteração da mesma
- Refatoração do importador de campos das oportunidades para funcionar com os novos tipos de campos
- Exibe o id do campo na configuração do formulário
- Possibilidade de adicionar campos do espaço e dos agentes responsável e coletivo para preenchimento na ficha de inscrição de oportunidade (refs #1467 e #1468)
- Novo tipo de campo Caixa de verificação
- Novo tipo de campo `brPhone` para os formulários de inscrição em oportunidades
- Novo tipo de campo de listagem de pessoas nos formulários de oportunidades
- Novo tipo de campo para lista de links
- Adiciona possibilidade de informar valor diferente do label para campos de checkboxes e select.
- Avança para o próximo campo da oportunidade com a tecla enter ou setinha do celular (refs #1475)
- Endpoint para reconsolidar as avaliações das inscrições (`/opportunity/reconsolidateResults/{opportunity_id}`)
- Busca por palavra-chave na lista de inscrições buscando na api
- Botão para exportar as inscrições ainda não enviadas
- Campos de URL e email das fichas de inscrição agora abrem em novas abas do navegador
- Melhoria de performance na listagem de inscrições
- A definiçao de campos obrigatórios dos agentes deve ser feita adicionando os campos obrigatórios à ficha de inscrição (refs: #1467)
- Adiciona data e hora ao nome do arquivo das planilhas de inscritos
- Importação contínua de inscrições da fase anterior, possibilitando novas inscrições selecionadas serem importadas

#### Correções
- Corrige sobrecarga/timeout da página quando ocorre acesso direto à URL `/busca/#`, sem nenhum parâmetro.
- Força o tipo inteiro int no header de retorno dos metadados das consultas à api (header `API-Metadata`)
- Adiciona label para o campo `_type`
- Corrige validação do valor '0' em campos obrigatórios das oportunidades
- Corrige deleção de entidades e adiciona diálogo de confirmação antes da exclusão
- Corrige busca por ownerEntity na api de oportunidades
- Corrige seleção manual de avaliadores, que não exibia corretamente os avaliadores da inscrição
- Corrige link para inscrição no aba de avaliações para usuários administradores
- Corrige salvamento de critérios de avaliação técnica que, em algumas situações, podia deixar critérios órfãos de seções, quebrando o formulário de avaliação

#### Outros
- remove versão 1 da api de leitura

### Modificações nao funcionais no código
#### Utilidades
- Função para criar arquivo de documentação das configurações
- Script para executar scripts dentro do container de desenvolvimento
- Adiciona diagrama ER na pasta de documentação
- adiciona o `less` e o `vim` à imagem Docker

#### Melhorias e refatorações
- Possibilita a configuração de HTTPS pela variável de ambiente `MAPAS_HTTPS = true`
- Adiciona automaticamente funções `serialize` e `unserialize` para metadados do tipo `json`
- Refatoração do arquivo base de configurações e do arquivo de configuração para desenvolvimento;
- Melhorias nos scripts de desenvolvimento;
- Possibilita configuração de inicialização do php (ini_set) por rota utilizando a configuraçao ini.set
- nos PUT e PATCH das entidades, utiliza as funções `delete`, `undelete`, `archive`, `publish`, `unpublish` quando há mudança no status da entidade
- Transforma método `Entity::getEntityTypeLabel` estático
- Validação de upload de arquivos retornando mensagens de erro no lugar de status code 403
- Refatoraçao da criação dos caches de permissão para execurarem paralelamente impedindo criação de fila
- Modifica método `unregisterEntityMetadata` para permitir desresgistrar todos os metadados registrados
- Possibilidade de configurar o caminho da pasta de arquivos privados
- Adiciona ao Dockerfile suporte ao Redis para utilizaçào como cache
- Possibilidade de configurar o local de salvamento das sessões (caminho dos arquivos ou Redis)
- Refatoração do registro de tipos de campos das oportunidades, agrupando-os todos no módulo `RegistrationFieldTypes`
- Substitui o `uglify-js` pelo `terser` para possibilitar utilização de ECMAScript >= 6 (refs: #1488)
- Possibilidade de definição de valor padrão para os metadados (refs: #1477)
- Melhora a performance do formulário de inscrição renderizando utilizando one way data binding onde possível (Refs: #1483)
- Adiciona possibilidade de definir um valor padrão para o `RegistrationFieldType`
- Expõe a configuração do `RegistrationFieldConfiguration` no json da entidade
- Faz o segundo parâmetro da função env ser opcional
- Adiciona pacote para validação de contas bancárias
- Refatora métodos `disableAccessControl` e `enableAccessControl` utilizando um contador para possibilitar chamadas aninhadas
- Para uma inicialização mais rápida, no entrypoint da imagem docker só executa o `deploy.sh` quando a versão do mapas mudar, se não executa somente o `db-update.sh`
- Possibilidade de configurar o prefixo do número das inscrições
- Atualiza bibliotecas PHP
- Refatora as colunas `object_type` para serem do tipo ENUM e não do tipo VARCHAR
- Remove o `final` do construct do AuthProvider para possibilitar utilização de valores padrão nos provedores de autenticação
- Considera que o post no index (`EntityControlle::POST_index`) vem por ajax
- Remove o cache do apt para reduzir o tamanho da imagem
- Adiciona `Trait\RepositoryKeyword` ao repositório de inscriçòes (`Repositories\Registration`)
- Possibilidade de configuração do tile server dos mapas pela chave `maps.tileServer` ou pela variável de ambiente `MAPS_TILESERVER`
- Arquivos de proxy do Doctrine agora ficam na pasta `protected/DoctrineProxies` e são gerados automaticamente se não existirem
- Cria a pasta `private-files` se ela não existir
- Registra metadado cnpj e razaoSocial para os espaços
- Adiciona metodo `findByProjectAndOpportunityMeta` no repositorio de oportunidade
- Possibilidade de bloquear edição de campos de oportunidades pela variável js `jsObject['blockedOpportunityFields']`
- Modifica o valor padrão da configuração `mailer.protocol` para `null`
- Adiciona método `findIds` à classe `ApiQuery`, que retorna somente os ids das entidades encontradas
- Move a função `apiQuery` do `Traits/ControllerAPI` para a classe `EntityController` para que possa ser utilizada mesmo em controllers que não usem o trait
- Criação paralela de caches de permissão `pcache`
- Só executa o flush do `persisPCachePendingQueue` se algum objeto foi criado
- Refatora a coluna `action` da tabela `pcache` para ser do tipo ENUM e não do tipo VARCHAR
- Refatora o log do `pcache` adicionando na mensagem o tempo de execução
- Evita que o pcache de um mesmo usuário seja processado mais de uma vez para o mesmo objeto
- Possibilita que um objeto não seja colocado na fila de recriação de cache, utilizando a propriedade `__skipQueuingPCacheRecreation = true`,
- adiciona funcao `findRegistrationDateByIds` no repositorio de `Opportunity` (refs #1568)
- Refatora maneira como os avaliadores são desativados no banco (refs #1658)
- Refatoração do registro de roles para permitir a criação de novos roles por plugins (refs: #1569)
- No entrypoint do container, modifica o status das entradas da fila de criação de cache de permissão para que volte a ser processado
- Nova classe de exception `BadRequest`
- Refatoração na classe `Controller` para possibilitar o instanciamento múltiplo de controladores
- Move o js do `MapasCulturais.AjaxUpload` e do `MapasCulturais.Remove` do `editable.js` para o `mapasculturais.js,` para que estejam disponíveis nas páginas que não são de edição
- Utiliza o método `Entity::setStatus()` nos traits que manipulam os status das entidades
- Melhora o autocomplete do método `App::repo()->find`
- Adiciona o método `registerRegistrationMetadata` no trait `Traits/RegisterFunctions`
- Refatora o `Opportunity::getSentRegistration` para só pegar do banco as inscrições enviadas
- Trata retorno da funcao `valueToString` dos métodos de avaliacao simplificada e documental para retornar o $value quando definido

#### Correções
- Adiciona função fixPosition na diretiva editBox
- Adiciona parâmetro ao Entity::getPropertiesMetadata para retornar também os nomes das colunas das propriedades
- Corrige criação de entidades de subsites após um `$entity->em->clear()`
- Corrige função `Traits\EntityMetadata::canUserViewPrivateData` que estava quebrando quando o usuário estava deslogado
- Correção dos teste para funcionar com as demais modificações e melhorias
- Correçào de vulnerabilidades (XSS)
- Atualiza api do cep aberto para versão 3 e adiciona arquivo de configuração para configurar o token no docker
- Dispara exceção caso tente definir o valor de um metadado não registrado
- Previne chamadas desnecessárias às apis de avaliações e inscrições
- Remove `catch(\Exception $e)` no `RoutManager` para que os erros 500 apareçam no log de erros
- Fixa a versão do composer para v1.10.16 para evitar a quebra do build por conta do lançamento do composer 2.0.0
- Corrige funçao `__env_not_false`
- Corrige captura de exception no `recreatePermissionsCache`
- Corrige erro na funcao `createZipOfEntityFiles` ao receber um array multidimensional (grupos de arquivos não únicos)
- Corrige nome da sequencia da tabela pcache no mapeamento do doctrine
- Corrige permissão de visualização de campos privados das inscrições para os avaliadores incluidos fora da distribuição das avaliações (precisa regerar o pcache para aplicar a correção) (refs #1630)
- Corrige verificação de permissão dos metadados de Registration
- Interrompe execução do script no caso de entrar no modo offline (configuração `app.offline`)
- Corrige `ErrorException` no `Trait\EntityAgentRelation` quando não havia usuários com controle da entidade, que podia quebrar a geração de `pcache`
- Corrige mensagem da revisão de entidade criada quando esta não é criada pelo endpoint
- Correções na verificação de permissão para avaliar incrição

#### Novos hooks
- template hooks no footer
- Hook `mapasculturais.isEditable` para manipular o resultado da função `Theme::isEditable`
- Template hook `main-header` com sufixos `begin` e `end` no `header.php`
- Yemplate hooks nas seções da home
- Hooks para manipular os assets: `assets(filename)` e `assets(filename):url`
- Template hooks nos headers das páginas do painel (`panel-header`)
- Template hook `categories-messages` na seção de configuração de opções (categorias) das oportunidades
- Hook para manipular permissões no formato `can(<EntityName>.action)`
- Executa o hook `auth.login` após definir o usuário logado
- Template hook na tabela de inscritos: `registration-list-header` e `registration-list-item`
- Hook `controller(opportunity).reconsolidateResult` para possibilidar manipulação do array de avaliações antes da reconsolidação
- Hook `entity(Registration).consolidateResult` para possibilitar a filtragem do resultado consolidado das avaliações
- Template hooks no início e no fim das sidebars das singles: `sidebar-left` e `sidebar-right`
- Template hook `header-inscrito:actions` nos botões da tabela de inscritos nas oportunidades
- Hook `opportunity.registrations.reportCSV` para manipular o CSV de inscritos em oportunidades
- Template hook `entity-opportunities` na aba de oportunidades das entidades
- Template hooks nos formulários dos métodos de avaliação: `evaluationForm.<evaluationMethod>`
- Hook para manipular a mudança de status: `entity(<EntityName>).setStatus(<status>)`

#### documentação
- PHPDoc nas classes `App`, `Entities\AgenztRelation`, `Definitions\Taxonomy`, `Definitions\RegistrationFieldType`, `Definitions\FileGroup`, `Entities/RegistrationEvaluation.php`, `Entities/EvaluationMethodConfigurationAgentRelation.php`
- Correções no PHPDoc para o phpDocumentor
- Corrige PHPDoc do método `findByOpportunityAndUser` do repositório de avaliações
- Documentação das chaves dos arquivos de configuração

## [4.6.0] - 2019-07-22
### Novas Funcionalidades
- endpoint para criação de procurações
- endpoints para confirmar presença ou interesse em eventos
- endpoint para retornar informações da instalação
- seletor de status no header da ficha de inscrição para usuários com permissão para mudar o status da inscrição
- retorna a reccurrence_string no endpoint api/event/findOccurrences (string utilizada para confirmação / interesse de eventos)
- proprietários das oportunidades podem modificar o status das inscrições enviadas após o resultado da oportunidade ser publicado
- botão para proponente reenviar inscrição no caso de ter sua inscrição reaberta após a divulgação dos resultados

### Melhorias
- max-height nos menus dropdown da busca
- faz campos de url e email das fichas de inscrição abrirem em nova aba
- melhorias nos testes (Atualizado phpunit, novo factory para criação de entidades)
- possibilidade de rodar um único teste utilizando o script dev-scripts/run-tests.sh
- melhora o log de teste de conexão com o banco do entrypoint.sh
- novas traduções para o espanhol
- previne erro fatal quando ocorre erro ao tentar criar arquivo zip

### Correção
- correções nas documentações das APIs
- corrige permissãos de oportunidades herdadas da entidade dona da oportunidade
- corrige associação de eventos com projetos
- corrige erro da api de ocorrencia de eventos quando não encontrava nenhum espaço
- correções nos templates de email
- corrige erro que ocorria com selos vencidos
- remove redirecionamento específico do tema do MinC
- corrige problema que quebrava o edit-box do upload de arquivos no caso de haver um registrationFieldConfiguration com id igual ao do registrationFileConfiguration

## [4.5.1] - 2019-02-26
### Melhorias
- Marca a obrigatoriedade do campo "Área de atuação" dos agentes (ref. #121)
- Melhora ícones do painel admin, e highlight da página em questão gestão de usuários/admins (ref. #204)

### Correções
- Remove hooks usados apenas pelo tema baseminc para repositório apropriado
- Remove hook específico do tema baseminc para repositório apropriado

## [4.5.0] - 2018-12-20
### Melhorias
- Proprietário da oportunidade pode devolver uma avaliação já enviada para que o avaliador realize a revisão/alteração da mesma;
- Avaliador pode acompanhar, em seu painel admin, editais que possuem mais de uma fase;
- Agentes culturais agora não possuem mais acesso à inscrição da oportunidade RCV pelas URLs do Mapas;

#### Correção
- Corrige sobrecarga/timeout da página quando ocorre acesso direto à URL '/busca/#', sem nenhum parâmetro.
-

## [4.4.9] - 2018-12-14
### Correções
- Corrige minificação dos scripts

## [4.4.8] - 2018-11-30
### Melhoria
- Exibe o número de inscrições conforme o filtro selecionado;

### Correções
- Corrige alguns casos onde o filtro da aba inscritos não funciona parâmetro "Inválida";
- Corrige typos na documentação

## [4.4.7] - 2018-11-13
### Correções
- corrige loop infinito no recreatePermissionCache quando há referência circular nas entidades

## [4.4.7.1] - 2018-11-22
### Melhorias
- Melhorias de usabilidade para admin ao adicionar/remover avaliadores para cada inscrição. (culturagovbr/mapasculturais#216)

### Correções
- Corrige link da avaliação na listagem geral para dono do edital (culturagovbr/mapasculturais#229)

## [4.4.6] - 2018-11-07
### Correções
- corrige link para download do arquivo de modelo em campos de anexo das inscrições

## [4.4.5.3] - 2018-10-29
### Correção
- Corrige erro na geração do report de avaliações técnicas sem campo de exequibilidade

## [4.4.5.2] - 2018-10-26
### Correção
- Corrige exibição de eventos juntamente com agentes no filtro dos mesmos

## [4.4.5] - 2018-10-19
### Melhorias
- Exibe número total de inscrições e avaliações nas respectivas abas, orientando melhor o dono do edital e avaliadores

## [4.4.4] - 2018-10-17
### Melhorias
- Inclui inscrições não avaliadas na exportação da planilha para o proprietário do edital;
- Melhorias nas labels relacionadas à exequibilidade da inscrição nas exportações;

## [4.4.3] - 2018-10-11
### Melhorias
- Proprietário da oportunidade não pode alterar notas das avaliações

### Ajustes
- Aprimora verificação de preenchimento do campo de exequibilidade

## [4.4.2] - 2018-10-10
### Melhorias
- Novas traduções
- Possibilita que o tema defina um arquivo image-transformations.php
- Correção do botão remover agente da ficha de inscricao
- Refatora scripts de desenvolvimento com docker
- Adiciona script para rodar os testes com o docker

## [4.4.1] - 2018-10-05
- melhorias relacionadas ao permission cache
- correção no deploy da refatoração do número da inscrição

## [4.4.0] - 2018-10-10
### Melhorias
- o número da inscrição agora permanece o mesmo entre as fases das oportunidades
- refatoração da forma como o pcache é mantido atualizado: agora acontece por um processo em background no servidor

## [4.3.5] - 2018-10-10
### Melhorias
- Adiciona campo metadado `event_attendance`para registrar público presente nos eventos
- Adiciona critério de inabilitação por exequibilidade em avaliações técnicas

## [4.3.4] - 2018-10-10
### Melhorias
- Melhoria em botão de solicitação de recurso (módulo de oportunidades)
- Corrige Dockerfile, adicionando suporte JPEG ao GD

## [4.3.3] - 2018-09-14
### Correções
- Corrige exibição de caracteres HTML maliciosos

## [4.3.2] - 2018-09-11
### Correções
- Corrige envio da notificação ao avaliador ao ser convidado pelo admin da oportunidade
- Corrige cores configuradas pelo painel não aplicadas no Tema Personalizável
- Corrige ícone "+" para adicionar um novo selo

## [4.3.1] - 2018-09-14
### Correções
- Corrige bug das cores personalizadas via painel. Elas não eram aplicadas ao tema extendido do Subsite (#211);
- Modificado range de datas dos datepickers para 10 anos pra frente;

## [4.3.0] - 2018-09-03
### Correções
- Corrige bug no css que agrupava todos os selos, no painel de subsite, ao adicionar um selo verificador (#209)
- Fixa a versão do browser-detector, para que funcione em versões mais antigas do php
- Substitui tags php de abertura e fechamento _'<?=' por '<?php echo...'_
- Corrige versão do BrowserDetector que quebrava instalações com php menor que 7.0
- Fix correções para não inserir registros na tabela pcache com usuários nulos
- Melhorias na tela de gerenciamento de usuários
- Adiciona constraint na tabela de oportuniades para não aceitar `agent_id` nulo

### Documentação
- Adiciona documentação da API para agentes, eventos, projetos, selos e espaços

## [4.2.0] - 2018-08-17
### Diversos
- corrige verificação de permissão para visualização no caso de inscrições em rascunho
- previne erro ao criar nova fase quando a primeira fase ainda não tem as datas definidas
- corrige identificação de HTTPS quando rodando atrás de um proxy
- correção na tela de admin de usuários
- mudança de valor padrão para visibilidade de localização dos agentes

### Docker
- Dockerfile para utilização em produção com docker-compose.yml de modelo
- novo Dockerfile de desenvolvimento que roda com o built-in webserver do php e script para iniciar o desenvolvimento em apenar um comando

### Localizaçao
- possibilita que seja usado mais de um idioma para o mapas, que será traduzido de acordo com o navegador do usuário
- novas strings localizadas

### Oportunidades
- adiciona as colunas data e hora de envio das inscrições à planilha exportada com a lista de inscritos;
- melhora acompanhamento das inscrições em rascunho, possibilita que o gerente da oportunidade acesse inscrições com status rascunho;
- target blank no botão de download do regulamento das oportunidades

### melhorias na interface de filtragem das inscrições de oportunidades:
- alterada listagem de filtros de checkbox para dropdown;
- exibe as colunas selecionadas como tags;
- possibilita que o gerente filtre pelos campos de seleção única das fases anteriores

### melhorias na interface de filtragem das avaliações de oportunidades:
- adiciona filtro por status da avaliação
- adiciona filtros para avaliadores
- exibe total de avaliações selecionadas

## [4.1.2] - 2018-08-08
- Corrige link de login para redirecionar usuário após o login na página da oportunidade (ref. #143)
- Envia e-mails de contato para os admins do subsite via BCC, e mantém apenas um e-mail da entidade/responsável para receber pelo campo TO (ref #174)
- Corrige função env do config.php utilizado pelas imagens docker que não estava aceitando false como valor.
- Dockerfile de desenvolvimento e script para iniciar desenvolvimento.

## [4.1.1] - 2018-07-31
Corrige erro de tabela apontando para sequencia errada

## [4.1.0] - 2018-07-31
- Novo painel de administração de usuários

- Realizar logout do ID Cutura ao utilizar o menu sair;
- Alterar o serviço de geolocalização para utilizar o Google;
- Incluir diferenciação para o "Meu Perfil";
- Incluir o separador dos "Informações Geográficas";
- Correção ao utilizar geocoder do google na busca por endereço no Mapa;
- Correção de envio de mensages de contato para o email privado do agente responsável;

* No perfil do agente, exibe os grupos que ele faz parte em relacionamentos com outras entidades ([#157](https://github.com/mapasculturais/mapasculturais/issues/157))
* Faz com que os temas presente no diretório `themes` sejam ativados automaticamente. ([#170](https://github.com/mapasculturais/mapasculturais/issues/170))
* Adiciona o campo referente ao shortcuts (singleUrl por exemplo) ao chamar a API describe.
* Adiciona a opção `Meu Perfil` aos menus, direcionando para o agente padrão. ([#151](https://github.com/mapasculturais/mapasculturais/issues/151))
* Separa informações geográficas, geradas automaticamente, do endereço informado pelo agente ([#189](https://github.com/mapasculturais/mapasculturais/issues/189))
* Corrige bug ao utilizar Geocoder do Google e a busca por endereço no mapa ([#202](https://github.com/mapasculturais/mapasculturais/issues/202))
* Remove botão excluir definitivamente, problemas de permissão ([#160](https://github.com/mapasculturais/mapasculturais/issues/160))
* Fix envio de e-mails para email privado do agente responsável ([#174](https://github.com/mapasculturais/mapasculturais/issues/174))
* Cria hook para permitir mudar os destinatários dos forms de contato e denúncia ([#200](https://github.com/mapasculturais/mapasculturais/issues/200))
* Corrige retorno de URLs de arquivos privados via API ([#192](https://github.com/mapasculturais/mapasculturais/issues/192))
* Corrige update de dados geográfico ao posicionar o PIN no mapa ([#188](https://github.com/mapasculturais/mapasculturais/issues/188))

## [4.0.0] - 2018-07-30
- Corrige campo de bairro quando se utiliza um CEP geral de uma cidade e a informação de bairro vem vazia
- Adicona ao "describe" da API a lista dos grupos de arquivos disponíveis para o seletor @files.

- Faz com que a pesquisa por palavra-chave para eventos seja executada usando o nome do espaço e o nome do evento.
- Corrige a posição dos marcadores de possição no mapa.
- Corrige os erros de interface para validação de campos de data e retorno JS de edição de ocorrências pendentes por usuários não-admin (Issue #1111)
- Adicona ao "describe" da API a lista dos grupos de arquivos disponíveis para o seletor @files.
- Altera a propriedade `app.geoDivisionsHierarchy` no config, adicionando o atributo `[showLayer]` para isso alterando a representação da estrutura de dados.
- Acrescenra taxonomias personallizadas na extração de planilhas (#145)
- Na página de inscrição em uma oportunidade, o campo "Agente responsável" já vem com o Agente Padrão do usuário logado preenchido
- Adiciona opção para ordenação na busca quando a opção de visualização por lista é selecionada.
- Após fazer login, redireciona usuário para página em que estava navegando
- Envia e-mails com as mensagens de denúncia apenas para os admins do subsite, e e-mails das mensagens de contato para os admins do subsite, a entidade e responsável

## [3.3] - 2017-08-17
### Novas Seleções na API (@SELECT)
- **isVerified** - retorna um booleano que diz se a entidade tem algum dos selos certificadores aplicado;
- **seals** - retornar todos os selos aplicados a entidade
- **verifiedSeals** - retorna os selos certificadores aplicados

### Correções
- internacionalização da diretiva angular que estava em espanhol
- chamada da API relations.{_,relation.{_}}

## [3.3.7] - 2017-12-13
### Alterações
- Adiciona tipo de espaço Núcleos de Produção Digital

## [3.3.6] - 2017-12-12
### Alterações
- redireciona o usuário para a edição do perfil enquanto ele não tiver o perfil publicado
- omite o botão arquivar para o agente padrão
- verifica a permissão de arquivar ou deletar ao mudar o status para ARCHIVED e TRASH
- habilita a action POST eventOccurrence.index para compatibilidade da api de escrita
- não permite que entidades sejam criadas com o owner ou parent não publicados (refs: culturagovbr/mapasculturais#108)
- melhor tratamento de erros 500 e 403 em requisições ajax
- corrige a resolução da prioridade entre hooks que utilizam regex
- melhorias e correções no módulo de denúncia/sugestões
- Correção de erro na visualização do botão de impressão de selos por usuários anônimos
- Correção da ordem de execução dos hooks com mesma prioridade

## [3.3.5] - 2017-09-19
### Correções
- Chamada por wildcard no @select da API para as relações das entidade (subquery)

## [3.3.4] - 2017-09-14
### Alterações
- retira a codificação das propriedades das entidades para evitar problemas de compatibilidade
- corrige #1302
- corrige serialização do objeto subsite no php 5.5

## [3.3.2] - 2017-09-02
### Correções
- Fix tipologias adiciona pontos de memoria a subsite-types
- Corrige o bug que estava impedindo o update_timestamp de ser atualizado
- Atualiza o update_timestamp baseado na data da última revisão

## [3.3.1] - 2017-08-17
### Correções
- Valida os campos impedindo que sejam utilizadas algumas tags html no conteúdo salvo.

## [3.2] - 2017-07-06
### Link para Instagram
Adiciona link para Instagram na lista de links das redes sociais das entidades

O usuário pode adicionar seu username do instagram no formato @username, e o link o leva para seu perfil no site do Instagram

### Recorte manual de imagens
Permite que o usuário recorte manualmente as fotos enviadas para o avatar e para a imagem de cabeçalho

### Campo de descrição para imagens da galeria
Agora é possível adicionar uma descrição para as fotos da galeria, que são exibidas embaixo da imagem quando a galeria é aberta

### Substituição de textos
- Agora a interface não fala mais em "ocorrência" de eventos, mas em "local e data"
- A aba Permissões, que mostra os agentes que tem controle sobre a entidade, passa a se chamar Reponsáveis

### Correções
- Cor dos pins dos espaços nos subsites (https://github.com/mapasculturais/mapasculturais/issues/69)

### Exportação de planilha
- Adicionado a possibilidade de gerar uma planilha a partir dos perfis de espaço, agente e projeto
- Mudando a estrutura da planilha de eventos, com os dados separados (ver https://github.com/hacklabr/mapasculturais/issues/1165)

## [3.2.2] - 2017-08-17
### Correçoes
- corrige array salvo com os ids dos selos verificadores do subsite para salvar os ids como inteiro
- o método register dos módulos não estava sendo chamado
- correção das permissões de superAdmin e admin entre subsites

### Ajustes
- hook para alteracao dos administradores das entidades tornando possível bypassar o subsiteId da entidade

## [3.2.1] - 2017-08-02
### Configuração de Filtros
Corrige a configuração da chave `options` de um filtro na busca, sem que o filtro precise estar relacionado a Metadata, EntityType ou Term.
Ex:

```
'label' => i::__('Selos'),
'placeholder' => i::__('Selecione os Selos'),
'fieldType' => 'checklist',
'type' => 'custom',
'isArray' => true,
'isInline' => false,
'filter' => [
    'param' => '@seals',
    'value' => '{val}'
],
'options' => [
    ['value' => '1', 'label' => 'Selo 1'],
    ['value' => '2', 'label' => 'Selo 2'],
    ['value' => '3', 'label' => 'Selo 3'],
]
```

### Correçoes
- Correção do plugin que insere botão para impressão do certificado
- Adicionado novo hook no seal relation, permitindo que metadados não listados no core sejam possíveis de serem impressos no texto do certificado
- Correção ao tentar ceder propriedade de um selo

### Ajustes
- Removendo comportamento de abrir o primeiro campo de edição obrigatorio quando tentar salvar e ele não tiver preenchido. (apenas avisa)
