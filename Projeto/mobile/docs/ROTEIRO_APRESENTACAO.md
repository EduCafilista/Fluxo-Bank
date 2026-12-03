# Roteiro de apresentação (Dispositivos Móveis — 10 pts) — ~8 min

1. **Contexto (1 min):** app Android nativo em Java que consome a API REST Laravel do Fluxo Bank
   (hospedada no Render, banco PostgreSQL). Mesmo app atende o Checkpoint 4 da outra disciplina.
2. **Arquitetura (1 min):** Activities + ViewBinding · Retrofit/OkHttp/Gson · SessionManager (token) ·
   ApiCallback (tratamento de erros) · util (CpfValidator, Formatters).
3. **Demonstração (5 min):**
   - Cadastro com validação (mostrar um CPF inválido sendo recusado) → login (com 2FA, se ativo).
   - Tela inicial: saldo e resumo do dia.
   - Chaves Pix: cadastrar uma chave. Transferência: confirmar e ver o saldo atualizar.
   - Extrato (crédito verde / débito vermelho) · Cartões (bloquear, limite, compras on-line).
   - Perfil e segurança: bloquear/desbloquear conta · Sair.
4. **Requisitos da disciplina (1 min):** Android Studio/Java ✔ · integração com API (CRUD: chaves Pix,
   cartões) ✔ · Material Design ✔ · navegação, persistência de sessão, tratamento de erros e
   validação de entrada ✔.
5. **Limitações e próximos passos:** assinaturas, chamados e agendamentos; testes automatizados;
   armazenamento criptografado do token.
