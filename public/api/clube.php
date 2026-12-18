<?php
/* Clube RedNos: pontos por compra, jogo da memória do tigre e cupons de desconto.
   Vai em: public_html/api/clube.php
   Lê a configuração de clube-config.php (veja config.example.php no repositório):
   segredo, pasta_dados, senha_admin_hash e origens_permitidas.
   Os dados do clube ficam em <pasta_dados>/clube/dados.json, fora do alcance do público.
   Nada aqui vale dinheiro: pontos só viram cupons de desconto na loja. */

declare(strict_types=1);
date_default_timezone_set('America/Sao_Paulo');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/* ---------- REGRAS DO CLUBE (pode mudar aqui) ---------- */
const PONTOS_POR_REAL   = 0.10;   // 10% do valor: R$ 129,99 = 13 pontos
const CUSTO_JOGADA      = 5;      // pontos por partida
const VALIDADE_PONTOS   = 180;    // dias
const VALIDADE_CUPOM    = 30;     // dias
const PARES             = 8;      // 8 pares = 16 cartas
// prêmio pela habilidade: quanto menos jogadas para achar todos os pares, maior o desconto (sem sorteio)
const PREMIOS = [
  ['ate' => 12,  'pct' => 15, 'nome' => '15% de desconto'],
  ['ate' => 18,  'pct' => 10, 'nome' => '10% de desconto'],
  ['ate' => 999, 'pct' => 5,  'nome' => '5% de desconto'],
];

function responder(int $codigo, array $dados): void {
  http_response_code($codigo);
  echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
function erro(int $codigo, string $msg): void { responder($codigo, ['ok' => false, 'erro' => $msg]); }

/* ---------- configuração ---------- */
// Procura o clube-config.php primeiro na pasta acima do public_html (fora do alcance do público)
// e depois ao lado deste arquivo. Também aceita o caminho na variável de ambiente CLUBE_CONFIG.
$base = dirname($_SERVER['DOCUMENT_ROOT'] ?? __DIR__);
$arqCfg = '';
foreach ([(string)getenv('CLUBE_CONFIG'), $base . '/clube-config.php', __DIR__ . '/clube-config.php'] as $c) {
  if ($c !== '' && is_file($c)) { $arqCfg = $c; break; }
}
if ($arqCfg === '') erro(500, 'O clube ainda não foi configurado.');
$cfg = require $arqCfg;
if (!is_array($cfg) || empty($cfg['segredo']) || empty($cfg['pasta_dados']) || empty($cfg['senha_admin_hash'])) erro(500, 'Configuração inválida.');
// senha do painel: só o resumo (hash) dela fica na configuração
define('SENHA_ADMIN_HASH', (string)$cfg['senha_admin_hash']);
$SEGREDO = 'clube|' . (string)$cfg['segredo'];
$pasta = rtrim((string)$cfg['pasta_dados'], '/') . '/clube';
@mkdir($pasta, 0750, true);
if (!is_dir($pasta) || !is_writable($pasta)) erro(500, 'O servidor não conseguiu criar a pasta do clube.');
$ARQ = $pasta . '/dados.json';

/* ---------- regras públicas (para o jogo e o regulamento) ---------- */
function regras(): array {
  return ['pontos_por_real' => PONTOS_POR_REAL, 'custo_jogada' => CUSTO_JOGADA, 'validade_pontos_dias' => VALIDADE_PONTOS,
          'validade_cupom_dias' => VALIDADE_CUPOM, 'pares' => PARES, 'premios' => PREMIOS];
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['regras'])) responder(200, ['ok' => true, 'regras' => regras()]);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') erro(405, 'Use o clube pela página do site.');

/* ---------- só aceita pedidos vindos do próprio site ---------- */
$origem = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origem === '' && !empty($_SERVER['HTTP_REFERER'])) {
  $u = parse_url($_SERVER['HTTP_REFERER']);
  if (!empty($u['scheme']) && !empty($u['host'])) $origem = $u['scheme'] . '://' . $u['host'];
}
$origens = (array)($cfg['origens_permitidas'] ?? []);
if (!in_array($origem, $origens, true)) erro(403, 'Use o clube pela página do site.');

$ent = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($ent)) $ent = $_POST;
$acao = (string)($ent['acao'] ?? '');

// Endereço real do visitante (corrigido em 14/12/2026).
// O site passa pelo CDN da Hostinger, que acrescenta o endereço que ele viu no FIM da lista X-Forwarded-For.
// O começo da lista e os outros cabeçalhos o próprio visitante pode inventar, então não são usados.
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
  $lista = array_map('trim', explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']));
  $ultimo = (string)end($lista);
  if (filter_var($ultimo, FILTER_VALIDATE_IP)) $ip = $ultimo;
}
$idIp = substr(hash_hmac('sha256', 'ip:' . $ip, $SEGREDO), 0, 16);

/* ---------- banco de dados simples: um arquivo com trava ---------- */
function comDados(callable $f) {
  global $ARQ;
  $fp = fopen($ARQ, 'c+');
  if (!$fp) erro(500, 'O servidor não conseguiu abrir os dados do clube.');
  flock($fp, LOCK_EX);
  $d = json_decode((string)stream_get_contents($fp), true);
  if (!is_array($d)) $d = [];
  foreach (['clientes', 'pedidos', 'cupons', 'jogos', 'falhas', 'historico'] as $k) if (!isset($d[$k]) || !is_array($d[$k])) $d[$k] = [];
  $recusa = null;
  try { $res = $f($d); }
  catch (Recusa $e) { $recusa = $e; $res = null; }   // recusa: ainda grava (tentativas erradas contam)
  catch (Throwable $e) { flock($fp, LOCK_UN); fclose($fp); throw $e; }
  // limpeza: jogos parados há mais de 2 dias e falhas antigas
  $agora = time();
  foreach ($d['jogos'] as $g => $j) if ($agora - (int)($j['mexido'] ?? 0) > 172800) unset($d['jogos'][$g]);
  foreach ($d['falhas'] as $k => $l) { $d['falhas'][$k] = array_values(array_filter((array)$l, function ($t) use ($agora) { return $agora - (int)$t < 900; })); if (!$d['falhas'][$k]) unset($d['falhas'][$k]); }
  if (count($d['historico']) > 500) $d['historico'] = array_slice($d['historico'], -500);
  ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($d, JSON_UNESCAPED_UNICODE));
  fflush($fp); flock($fp, LOCK_UN); fclose($fp);
  if ($recusa) throw $recusa;
  return $res;
}
class Recusa extends Exception { public $http = 400; }
function recusa(string $msg, int $http = 400) { $e = new Recusa($msg); $e->http = $http; throw $e; }

function limpaCel(string $c): string {
  $c = preg_replace('/\D/', '', $c);
  if (strlen($c) > 11 && strpos($c, '55') === 0) $c = substr($c, 2);
  return (strlen($c) === 10 || strlen($c) === 11) ? $c : '';
}
function limpaPedido(string $p): string {
  $p = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', $p));
  return (strlen($p) >= 1 && strlen($p) <= 30) ? $p : '';
}
function saldo(array $cli): int {
  $s = 0; $agora = time();
  foreach ($cli['lotes'] ?? [] as $l) if ((int)$l['vence'] > $agora) $s += (int)$l['resto'];
  return $s;
}
function gastar(array &$cli, int $pts): bool {
  if (saldo($cli) < $pts) return false;
  usort($cli['lotes'], function ($a, $b) { return $a['vence'] <=> $b['vence']; });
  $agora = time();
  foreach ($cli['lotes'] as &$l) {
    if ($pts <= 0) break;
    if ((int)$l['vence'] <= $agora || (int)$l['resto'] <= 0) continue;
    $t = min($pts, (int)$l['resto']); $l['resto'] -= $t; $pts -= $t;
  }
  unset($l);
  return true;
}
function bloqueado(array $d, string $chave, int $max): bool { return count($d['falhas'][$chave] ?? []) >= $max; }
function token(string $cel): string {
  global $SEGREDO;
  $exp = (string)(time() + 43200);
  return $cel . '.' . $exp . '.' . substr(hash_hmac('sha256', "tk|$cel|$exp", $SEGREDO), 0, 32);
}
function quem(array $ent): string {
  global $SEGREDO;
  $p = explode('.', (string)($ent['token'] ?? ''));
  if (count($p) !== 3 || !ctype_digit($p[1]) || (int)$p[1] < time()) recusa('Sua sessão acabou. Entre de novo com o pedido e o celular.', 401);
  if (!hash_equals(substr(hash_hmac('sha256', "tk|{$p[0]}|{$p[1]}", $SEGREDO), 0, 32), $p[2])) recusa('Sua sessão acabou. Entre de novo com o pedido e o celular.', 401);
  return $p[0];
}
function cuponsDe(array $d, string $cel): array {
  $l = []; $agora = time();
  foreach ($d['cupons'] as $cod => $c) if ($c['cel'] === $cel) {
    $l[] = ['codigo' => $cod, 'premio' => $c['premio'], 'vence' => date('d/m/Y', (int)$c['vence']),
            'situacao' => $c['usado'] ? 'usado' : ((int)$c['vence'] < $agora ? 'vencido' : 'valido')];
  }
  return array_reverse($l);
}
function vistaJogo(array $j): array {
  $faces = [];
  foreach ($j['achados'] as $i) $faces[(string)$i] = $j['deck'][$i];
  return ['id' => $j['id'], 'cartas' => count($j['deck']), 'achados' => $faces, 'jogadas' => $j['jogadas']];
}
function premioPor(int $jogadas): array {
  foreach (PREMIOS as $p) if ($jogadas <= $p['ate']) return $p;
  return PREMIOS[count(PREMIOS) - 1];
}
function novoCodigo(array $d): string {
  $alf = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  do { $c = 'TIGRE-'; for ($i = 0; $i < 6; $i++) $c .= $alf[random_int(0, strlen($alf) - 1)]; } while (isset($d['cupons'][$c]));
  return $c;
}
function admin(array &$d, array $ent, string $idIp): void {
  // trava por aparelho (5 erros) e trava geral (20 erros de qualquer lugar em 15 minutos), para ninguém ficar chutando a senha
  if (bloqueado($d, 'adm:' . $idIp, 5)) recusa('Muitas tentativas de senha. Espere 15 minutos.', 429);
  if (bloqueado($d, 'adm:todos', 20)) recusa('Painel travado por 15 minutos por causa de muitas senhas erradas.', 429);
  if (!password_verify((string)($ent['senha'] ?? ''), SENHA_ADMIN_HASH)) { $d['falhas']['adm:' . $idIp][] = time(); $d['falhas']['adm:todos'][] = time(); recusa('Senha errada.', 403); }
}

try {
  $r = comDados(function (array &$d) use ($acao, $ent, $idIp) {
    $agora = time();
    switch ($acao) {

      /* ===== cliente ===== */
      case 'entrar': {
        if (bloqueado($d, 'ent:' . $idIp, 10)) recusa('Muitas tentativas. Espere 15 minutos e tente de novo.', 429);
        if (bloqueado($d, 'ent:todos', 100)) recusa('Muitas tentativas no site agora. Espere 15 minutos e tente de novo.', 429);
        $cel = limpaCel((string)($ent['celular'] ?? '')); $ped = limpaPedido((string)($ent['pedido'] ?? ''));
        if ($cel === '' || $ped === '') recusa('Digite o número do pedido e o celular com DDD.');
        if (($d['pedidos'][$ped] ?? '') !== $cel) { $d['falhas']['ent:' . $idIp][] = $agora; $d['falhas']['ent:todos'][] = $agora; recusa('Não achei esse pedido com esse celular. Confira os números ou chame a gente no WhatsApp.', 404); }
        return ['token' => token($cel), 'saldo' => saldo($d['clientes'][$cel] ?? []), 'cupons' => cuponsDe($d, $cel),
                'jogo' => isset($d['clientes'][$cel]['jogo'], $d['jogos'][$d['clientes'][$cel]['jogo']]) ? vistaJogo($d['jogos'][$d['clientes'][$cel]['jogo']]) : null];
      }
      case 'conta': {
        $cel = quem($ent);
        return ['saldo' => saldo($d['clientes'][$cel] ?? []), 'cupons' => cuponsDe($d, $cel)];
      }
      case 'jogar': {
        $cel = quem($ent);
        if (!isset($d['clientes'][$cel])) recusa('Conta não encontrada.', 404);
        $cli = &$d['clientes'][$cel];
        // partida já paga e não terminada: continua de onde parou, sem cobrar de novo
        if (!empty($cli['jogo']) && isset($d['jogos'][$cli['jogo']])) return ['jogo' => vistaJogo($d['jogos'][$cli['jogo']]), 'saldo' => saldo($cli), 'continuando' => true];
        if (!gastar($cli, CUSTO_JOGADA)) recusa('Você não tem pontos suficientes. Cada partida custa ' . CUSTO_JOGADA . ' pontos.');
        $deck = [];
        for ($i = 0; $i < PARES; $i++) { $deck[] = $i; $deck[] = $i; }
        for ($i = count($deck) - 1; $i > 0; $i--) { $k = random_int(0, $i); [$deck[$i], $deck[$k]] = [$deck[$k], $deck[$i]]; }
        $id = bin2hex(random_bytes(8));
        $d['jogos'][$id] = ['id' => $id, 'cel' => $cel, 'deck' => $deck, 'achados' => [], 'aberta' => null, 'jogadas' => 0, 'inicio' => $agora, 'mexido' => $agora];
        $cli['jogo'] = $id;
        $d['historico'][] = [$agora, 'jogada', $cel, -CUSTO_JOGADA];
        return ['jogo' => vistaJogo($d['jogos'][$id]), 'saldo' => saldo($cli), 'continuando' => false];
      }
      case 'virar': {
        $cel = quem($ent);
        $id = (string)($ent['jogo'] ?? ''); $i = (int)($ent['carta'] ?? -1);
        if (!isset($d['jogos'][$id]) || $d['jogos'][$id]['cel'] !== $cel) recusa('Essa partida não existe mais. Toque em jogar de novo.', 404);
        $j = &$d['jogos'][$id];
        if ($i < 0 || $i >= count($j['deck']) || in_array($i, $j['achados'], true)) recusa('Carta inválida.');
        $j['mexido'] = $agora;
        if ($j['aberta'] === null) { $j['aberta'] = $i; return ['face' => $j['deck'][$i]]; }
        $a = (int)$j['aberta'];
        if ($a === $i) return ['face' => $j['deck'][$i]];
        $j['aberta'] = null; $j['jogadas']++;
        $par = $j['deck'][$a] === $j['deck'][$i];
        if ($par) { $j['achados'][] = $a; $j['achados'][] = $i; }
        $res = ['face' => $j['deck'][$i], 'outra' => $a, 'faceOutra' => $j['deck'][$a], 'par' => $par, 'jogadas' => $j['jogadas']];
        if (count($j['achados']) === count($j['deck'])) {
          $p = premioPor((int)$j['jogadas']);
          $cod = novoCodigo($d);
          $d['cupons'][$cod] = ['cel' => $cel, 'premio' => $p['nome'], 'pct' => $p['pct'], 'jogadas' => $j['jogadas'], 'criado' => $agora, 'vence' => $agora + VALIDADE_CUPOM * 86400, 'usado' => null];
          $d['historico'][] = [$agora, 'cupom', $cel, $cod];
          unset($d['clientes'][$cel]['jogo']);
          unset($d['jogos'][$id]);
          $res['fim'] = ['codigo' => $cod, 'premio' => $p['nome'], 'vence' => date('d/m/Y', $agora + VALIDADE_CUPOM * 86400)];
          $res['saldo'] = saldo($d['clientes'][$cel]);
        }
        return $res;
      }

      /* ===== painel da loja ===== */
      case 'admin_entrar': { admin($d, $ent, $idIp); return ['regras' => regras()]; }
      case 'admin_dar': {
        admin($d, $ent, $idIp);
        $cel = limpaCel((string)($ent['celular'] ?? '')); $ped = limpaPedido((string)($ent['pedido'] ?? ''));
        $valor = (float)str_replace(',', '.', (string)($ent['valor'] ?? '0'));
        if ($ped === '') recusa('Número do pedido inválido.');
        if ($cel === '') recusa('Celular inválido. Use DDD + número.');
        if ($valor <= 0 || $valor > 100000) recusa('Valor inválido.');
        if (isset($d['pedidos'][$ped])) recusa('Esse pedido já ganhou pontos antes.');
        $pts = (int)round($valor * PONTOS_POR_REAL);
        if ($pts < 1) recusa('Esse valor não dá nenhum ponto.');
        $d['pedidos'][$ped] = $cel;
        if (!isset($d['clientes'][$cel])) $d['clientes'][$cel] = ['lotes' => [], 'criado' => $agora];
        $d['clientes'][$cel]['lotes'][] = ['pedido' => $ped, 'pts' => $pts, 'resto' => $pts, 'valor' => $valor, 'criado' => $agora, 'vence' => $agora + VALIDADE_PONTOS * 86400];
        $d['historico'][] = [$agora, 'pontos', $cel, $ped, $pts, $valor];
        return ['pontos' => $pts, 'saldo' => saldo($d['clientes'][$cel])];
      }
      case 'admin_cupom': {
        admin($d, $ent, $idIp);
        $cod = strtoupper(trim((string)($ent['codigo'] ?? '')));
        if (strpos($cod, 'TIGRE-') !== 0) $cod = 'TIGRE-' . $cod;
        $c = $d['cupons'][$cod] ?? null;
        if (!$c) recusa('Cupom não encontrado.', 404);
        $sit = $c['usado'] ? 'usado em ' . date('d/m/Y H:i', (int)$c['usado']) : ((int)$c['vence'] < $agora ? 'vencido' : 'válido');
        if (!empty($ent['usar'])) {
          if ($c['usado']) recusa('Esse cupom já foi usado em ' . date('d/m/Y H:i', (int)$c['usado']) . '.');
          if ((int)$c['vence'] < $agora) recusa('Esse cupom venceu em ' . date('d/m/Y', (int)$c['vence']) . '.');
          $d['cupons'][$cod]['usado'] = $agora;
          $d['historico'][] = [$agora, 'usado', $c['cel'], $cod];
          $sit = 'usado agora';
        }
        return ['codigo' => $cod, 'premio' => $c['premio'], 'celular' => $c['cel'], 'vence' => date('d/m/Y', (int)$c['vence']), 'situacao' => $sit];
      }
      case 'admin_cliente': {
        admin($d, $ent, $idIp);
        $cel = limpaCel((string)($ent['celular'] ?? ''));
        if ($cel === '' || !isset($d['clientes'][$cel])) recusa('Cliente não encontrado.', 404);
        $ped = [];
        foreach ($d['clientes'][$cel]['lotes'] as $l) $ped[] = ['pedido' => $l['pedido'], 'pontos' => $l['pts'], 'data' => date('d/m/Y', (int)$l['criado']), 'vence' => date('d/m/Y', (int)$l['vence'])];
        return ['celular' => $cel, 'saldo' => saldo($d['clientes'][$cel]), 'pedidos' => array_reverse($ped), 'cupons' => cuponsDe($d, $cel)];
      }
      case 'admin_resumo': {
        admin($d, $ent, $idIp);
        $ult = array_slice(array_reverse($d['historico']), 0, 40);
        $lin = [];
        foreach ($ult as $h) {
          $q = date('d/m H:i', (int)$h[0]);
          if ($h[1] === 'pontos') $lin[] = "$q  +{$h[4]} pontos  pedido {$h[3]}  cel {$h[2]}";
          elseif ($h[1] === 'jogada') $lin[] = "$q  partida  cel {$h[2]}";
          elseif ($h[1] === 'cupom') $lin[] = "$q  cupom {$h[3]} criado  cel {$h[2]}";
          elseif ($h[1] === 'usado') $lin[] = "$q  cupom {$h[3]} usado";
        }
        $validos = 0;
        foreach ($d['cupons'] as $c) if (!$c['usado'] && (int)$c['vence'] >= $agora) $validos++;
        return ['clientes' => count($d['clientes']), 'cupons_validos' => $validos, 'linhas' => $lin];
      }
    }
    recusa('Ação desconhecida.');
  });
  responder(200, ['ok' => true] + (array)$r);
} catch (Recusa $e) {
  erro($e->http, $e->getMessage());
}
