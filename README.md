# Clube RedNos: Memória do Tigre

Programa de pontos com jogo da memória, feito para a loja de camisetas RedNos.

Cada compra vira pontos. O cliente gasta os pontos em partidas de um jogo da memória (16 cartas, 8 pares) e, ao terminar, ganha um cupom de desconto. Não tem sorteio: quanto menos jogadas para achar todos os pares, maior o desconto.

## Como funciona

- **Pontos:** a loja lança os pontos pelo painel depois de confirmar o pagamento. Padrão: 10% do valor pago (R$ 129,99 = 13 pontos). Cada pedido ganha pontos uma vez só. Os pontos valem 180 dias.
- **Entrar:** o cliente entra com o número do pedido e o celular usado nele.
- **Jogar:** cada partida custa 5 pontos. Se o cliente sair no meio, continua de onde parou sem pagar de novo.
- **Prêmio:** até 12 jogadas = 15% de desconto, 13 a 18 = 10%, mais de 18 = 5%. O cupom (formato `TIGRE-XXXXXX`) vale 30 dias.
- **Painel da loja** (`/clube/admin.html`): dar pontos, conferir e marcar cupom como usado, ver um cliente e os últimos movimentos.

Toda a lógica do jogo roda no servidor: o navegador não sabe onde estão as cartas antes de virar, e o prêmio é calculado no servidor.

## Arquivos

```
public/
  api/clube.php            servidor (PHP): pontos, partidas, cupons e painel
  clube/index.html         o jogo
  clube/admin.html         painel da loja (protegido por senha)
  clube/regulamento.html   modelo de regulamento
  clube/clube-widget.js    botão "Jogar e ganhar" que abre o jogo por cima do site
config.example.php         modelo da configuração
```

## Requisitos

- Hospedagem com PHP 7.4 ou mais novo (testado em hospedagem compartilhada da Hostinger).
- Não precisa de banco de dados: os dados ficam num arquivo JSON, fora da pasta pública.

## Instalação

1. Copie o conteúdo de `public/` para o `public_html` do seu site (fica `public_html/api/clube.php` e `public_html/clube/...`).
2. Copie `config.example.php` para `clube-config.php` e coloque na pasta **acima** do `public_html`.
3. Preencha o `clube-config.php`:
   - `segredo`: gere com `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`
   - `pasta_dados`: uma pasta fora do `public_html` onde o PHP possa gravar.
   - `senha_admin_hash`: gere com `php -r "echo password_hash('SUA_SENHA_FORTE', PASSWORD_DEFAULT), PHP_EOL;"`
   - `origens_permitidas`: o endereço do seu site (com e sem www).
4. Em `public/clube/index.html` e `public/clube/regulamento.html`, troque `55DDDNUMERO` pelo WhatsApp da loja (só números, com 55 e DDD).
5. Para mostrar o botão no site, coloque antes de `</body>`:
   ```html
   <script src="/clube/clube-widget.js"></script>
   ```
6. Teste: abra `https://seusite.com.br/api/clube.php?regras` (deve responder `"ok":true`), entre no painel, lance pontos para um pedido de teste e jogue uma partida.

## Mudar as regras

No começo de `public/api/clube.php`:

```php
const PONTOS_POR_REAL   = 0.10;  // 10% do valor
const CUSTO_JOGADA      = 5;     // pontos por partida
const VALIDADE_PONTOS   = 180;   // dias
const VALIDADE_CUPOM    = 30;    // dias
const PARES             = 8;     // 8 pares = 16 cartas
const PREMIOS = [...];           // faixas de jogadas e desconto
```

Se mudar `PARES`, adicione figuras na lista `FIGURAS` em `clube/index.html`. Se mudar as regras, atualize também o `regulamento.html`.

## Segurança

- O `clube-config.php` e a pasta de dados nunca devem ficar dentro do `public_html` nem ir para o GitHub (o `.gitignore` já bloqueia).
- O servidor só aceita pedidos vindos dos endereços em `origens_permitidas`.
- Tentativas erradas são limitadas: 10 entradas erradas por aparelho e 100 no site todo a cada 15 minutos; no painel, 5 senhas erradas por aparelho e 20 no total.
- Use uma senha longa no painel.
- Pontos e cupons não valem dinheiro.

## Licença

MIT. Veja o arquivo [LICENSE](LICENSE).
