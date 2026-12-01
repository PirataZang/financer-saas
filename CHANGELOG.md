# Changelog

Todas as mudanças notáveis deste projeto ficam neste arquivo.

O formato segue o [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/)
e o projeto usa [Versionamento Semântico](https://semver.org/lang/pt-BR/).

<!--
INSTRUÇÕES PARA IA (Claude, Copilot, Cursor, ChatGPT…) — leia antes de editar.

Este arquivo é lido pelo DevScope (módulo Releases) na hora de lançar:
  - a seção "## [X.Y.Z] - AAAA-MM-DD" da versão vira a MENSAGEM DA TAG e as
    notas da Release no GitHub — escreva para quem vai ler a página da release;
  - se existe seção para a próxima patch, minor ou major, essa é a versão que
    o DevScope sugere. Então a versão escolhida aqui é a que vai ser lançada.

Como escrever:
  1. Levante o que mudou desde a última release, sem inventar nada:
       git log $(git describe --tags --abbrev=0)..HEAD --oneline
     e o diff quando a mensagem do commit não disser o efeito.
  2. Novidades entram em "## [Unreleased]". Na hora de lançar, renomeie para
     "## [X.Y.Z] - AAAA-MM-DD" e deixe um "## [Unreleased]" vazio acima dela.
  3. Agrupe em ### Added, ### Changed, ### Deprecated, ### Removed, ### Fixed e
     ### Security — nesta ordem, só os que tiverem item.
  4. Um item por mudança que o USUÁRIO percebe, não um por commit. Comece pelo
     efeito ("Login lembra o último e-mail"), não pela implementação
     ("refatora AuthService"). Nome da funcionalidade em negrito.
  5. Escolha a versão pelo maior impacto: algo removido ou incompatível →
     major; funcionalidade nova → minor; só correção ou ajuste pequeno → patch.
  6. Escreva no idioma deste arquivo. Não apague nem reescreva versões já
     lançadas.
-->

## [Unreleased]

### Added

- **Foto do usuário** (Usuários › Editar): aparece no menu do topo, na lista de usuários e no histórico de alterações,
  no lugar das iniciais. A tela recorta um quadrado no centro e reduz para 256 px antes de enviar. Quem não pode editar
  o usuário também não troca a foto dele, e a foto antiga é apagada do storage ao trocar, remover ou excluir o usuário.
- **Meu perfil** (menu do usuário no topo): qualquer pessoa troca a própria foto, o nome e a senha, sem precisar de
  permissão. A nova senha pede a senha atual e mantém a sessão aberta. O e-mail só é editável com a permissão de editar
  usuários; situação e permissões continuam em Usuários. Conta master troca foto e nome, e a senha só pelo banco.
- **Logo da empresa** (Configurações › Empresa): aparece no menu lateral, no seletor de empresa do topo e no portal do
  cliente (login e cabeçalho). A logo entra inteira num quadrado, sem corte, e mantém o fundo transparente.
- Foto e logo ficam num campo compacto ao lado do nome: clique na imagem para trocar, ✕ para remover. Ao escolher o
  arquivo abre o **ajuste de enquadramento**: arrastar para posicionar, zoom pelo controle, pela roda do mouse ou por
  +/−, e Redefinir. A foto é recortada em círculo; a logo pode ser afastada até aparecer inteira. A alteração só é
  gravada ao clicar em Salvar.
- **Imagens nos Documentos** pelo botão da toolbar ou colando (Ctrl+V): vão para o storage de arquivos em vez de ficar em
  base64 dentro do documento, e entram no PDF ao emitir. PNG, JPG, GIF ou WebP de até 5 MB.
- **Storage de arquivos compatível com S3** (container `storage`, RustFS). Cada arquivo pertence a uma empresa e só abre
  por link assinado que expira; em produção basta apontar o `.env` para AWS S3, R2 ou B2.

- **Nova tela de login** com painel do que o sistema faz, "Mostrar senha" e ajuda para quem não tem acesso.
- **Recuperação de senha**: em "Esqueci minha senha" a pessoa informa o e-mail, recebe um código de 6 dígitos (vale
  10 minutos, 5 tentativas) e escolhe a nova senha, o que encerra as sessões abertas. A resposta é a mesma exista ou
  não a conta, para a tela não revelar quem tem login; contas inativas e masters não recebem código. No máximo 3
  e-mails por conta a cada 15 minutos.

- **E-mail do portal do cliente** (Configurações › Portal do cliente › E-mail): o código de acesso chega com o nome da
  empresa como remetente e as respostas vão para o e-mail de contato dela. Opcionalmente, a empresa usa o próprio SMTP
  (ex.: Gmail com senha de app) para sair do seu endereço; se esse envio falhar, o código sai pelo e-mail do sistema.
  Botão para salvar e mandar um e-mail de teste. A senha fica criptografada e nunca volta pela API.

- **Documentos** (templates com variáveis): editor de folha A4 com toolbar e variáveis `{{Cliente.name}}`, `{{Projeto.*}}`,
  `{{Empresa.*}}`, `{{Valor}}` e `{{Data}}`, preenchidas ao emitir o PDF (dompdf). HTML sanitizado ao salvar; variável sem
  dado interrompe a emissão avisando o que falta. Permissões `documents.*`.
- **Integração com o Mercado Pago** (Configurações › Integrações): cada empresa conecta a própria conta com o Access Token (guardado criptografado) e o
  financeiro passa a receber, a cada 30 minutos, vendas e recebimentos por Pix, cartão e boleto, tarifas e
  estornos, compras e, se ligado em Editar, Pix/transferências enviados (via relatório Liberações; cada pedido gera um relatório na conta, por isso é opcional), em categorias da integração. Somente leitura: o sistema não cobra, não estorna e não transfere.
  Card com ativar/desativar, editar, sincronizar agora e remover (apaga tudo o que a integração trouxe).
- **Fila de jobs**: container `queue` e jobs por empresa para sincronizar e pedir o relatório de Pix enviados (o scheduler
  só enfileira); o relatório pedido é lido sozinho ~90 s depois, sem clicar de novo.
- **Lançamentos do Mercado Pago na tela de editar**: seção bloqueada "Dados do Mercado Pago" (ID, status, meio de
  pagamento, parcelas, valor, tarifa, líquido, estorno e datas). Tipo, valor, data e status ficam travados (também na API e
  no "Efetivar" em lote, porque o próximo sync os sobrescreveria); descrição, categoria e cliente continuam editáveis.
- **Painel do Mercado Pago no Dashboard Financeiro**: recebido, tarifas, estornos e líquido, e gráficos de rosca
  por meio de pagamento, status, destino do valor recebido e pagamentos feitos pela conta. Receitas mostram quanto
  veio do Mercado Pago, e um gráfico compara as origens.
- **Personalizar o dashboard**: cada usuário escolhe quais gráficos aparecem.
- **Dicas nos campos**: ícone ⓘ ao lado do rótulo explica o campo ao passar o mouse ou tocar.

- **Metas**: nova tela em Financeiro › Metas para acompanhar metas de **investimento** (juntar um valor até um prazo)
  e **tetos de gastos** (não passar de um valor no período). Cada meta cria a própria categoria: o que for lançado
  nela é o dinheiro separado da meta, com progresso, quanto falta, prazo, quanto guardar por mês e se a meta foi
  atingida. Botões para aportar, resgatar ou lançar um gasto direto na meta.
- **Dashboard financeiro**: novo card com o progresso das metas; os gráficos agora ficam lado a lado.

- **Portal do cliente**: novo acesso para os clientes da empresa, pensado para o celular. O cliente entra com o
  e-mail do cadastro e um código enviado por e-mail e acompanha seus projetos (etapas e progresso), suas contas
  (em aberto, vencidas e pagas, com a chave PIX para copiar) e os avisos da empresa. Só leitura.
- **Projetos** (menu Portal do cliente): projetos por cliente com status, datas e etapas ordenáveis; o progresso
  sai das etapas concluídas. Com histórico de alterações.
- **Avisos** (menu Portal do cliente): comunicados para todos os clientes ou para o cliente de um projeto.
- **Cliente na receita**: vincular uma receita a um cliente faz ela aparecer no portal dele como conta.
- **Configurações › Portal do cliente**: link do portal para enviar aos clientes, chave PIX e instruções de pagamento.
- **Link do portal em Configurações › Empresa**: copiar, enviar por WhatsApp ou e-mail com uma mensagem pronta, ou abrir.

### Fixed

- **Testes dentro do container** (`docker compose exec backend php artisan test`) não herdam mais `SEED_DEMO=true`
  do ambiente de desenvolvimento.
- **Lançamentos do Mercado Pago que sumiam**: um pagamento importado podia ficar sem o lançamento correspondente e
  nunca mais ser corrigido, porque a sincronização só revisita o que muda no Mercado Pago. O pagamento e os lançamentos
  agora são gravados juntos (se um falhar, nada fica pela metade e a próxima sincronização tenta de novo). O novo
  comando `php artisan mercadopago:rebuild` recria o que faltar a partir dos pagamentos já importados, sem chamar o
  Mercado Pago, e mantém excluído o que o usuário excluiu.
- **Sincronização do Mercado Pago relê os últimos 90 dias** a cada execução (pagamentos e o relatório de Pix e
  transferências enviados), em vez de pegar só o que mudou desde a última vez. Um lançamento que se perder volta na
  sincronização seguinte, sem duplicar e sem desfazer o que o usuário excluiu.
- **Chave do app**: o `docker-compose` passava um `APP_KEY` vazio que anulava o do `backend/.env`.
- **E-mails**: o backend cria as pastas de cache/views do Laravel na subida do container; sem elas, nenhum
  e-mail era renderizado.

### Security

- **PHP 8.3.36** na imagem do backend (correções de memória CVE-2026-109618 e CVE-2026-109619).
- **Banco e Redis** só escutam no loopback do servidor (acesso remoto por túnel SSH).
- **Cabeçalhos de segurança** em toda resposta da API (sem cache, sem iframe, sem MIME sniffing, HSTS em HTTPS).
- **Contas de demonstração** (master `test@example.com` / `1234`) só são criadas com `SEED_DEMO=true` e fora de produção.
  Sem a variável, uma conta de demonstração que ainda use a senha padrão é desativada na subida.
- **Usuários**: quem tem `users.update` não altera mais senha, dados ou permissões de um usuário que tenha permissões
  que ele próprio não tem (pela tela ou pela importação). Antes dava para trocar a senha de um administrador e entrar
  como ele.
- **Troca de senha encerra as sessões abertas** daquele usuário.
- **Login**: 10 erros seguidos bloqueiam a conta por 15 minutos, de qualquer IP; e-mail inexistente responde no mesmo
  tempo que senha errada.
- **docker-compose** sobe sem debug e como produção quando o `.env` não diz o contrário, exige `DB_PASSWORD` e
  `REDIS_PASSWORD` (não há mais senha padrão no repositório) e publica a API só no loopback do host.
- **Dependências**: Laravel 13.44 e componentes Symfony atualizados, corrigindo 14 alertas (entre eles STARTTLS do
  `symfony/mailer` contornável por man-in-the-middle e injeção de cabeçalho no `symfony/mime`).
- **Listagens** de usuários, clientes e empresas limitadas a 100 registros por página; histórico de usuário master não
  aparece mais em `/activity-log`; `GET /` não informa mais o ambiente.
