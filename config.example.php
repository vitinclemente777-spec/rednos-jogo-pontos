<?php
/* Modelo de configuração do Clube.
   1. Copie este arquivo para clube-config.php.
   2. Coloque o clube-config.php na pasta ACIMA do public_html (fora do alcance do público).
      Se não puder, ele também funciona ao lado do api/clube.php, mas fora do public_html é mais seguro.
   3. Preencha os valores abaixo. Nunca suba o clube-config.php para o GitHub. */
return [
  // Texto longo e aleatório. Assina as sessões dos clientes. Gere um com:
  //   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
  'segredo' => 'TROQUE_POR_UM_TEXTO_ALEATORIO_LONGO',

  // Pasta onde o clube guarda os dados (clientes, pedidos, cupons). Precisa ficar FORA do public_html.
  // Exemplo na Hostinger: /home/u000000000/domains/seusite.com.br/dados
  'pasta_dados' => '/caminho/fora/do/public_html/dados',

  // Resumo (hash) da senha do painel /clube/admin.html. Gere com:
  //   php -r "echo password_hash('SUA_SENHA_FORTE', PASSWORD_DEFAULT), PHP_EOL;"
  'senha_admin_hash' => 'COLE_AQUI_O_HASH_DA_SENHA',

  // Endereços do seu site que podem usar o clube.
  'origens_permitidas' => ['https://seusite.com.br', 'https://www.seusite.com.br'],
];
