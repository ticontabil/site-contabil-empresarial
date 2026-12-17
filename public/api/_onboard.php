<?php
/**
 * Entrada do /onboard (senha ONBOARD_PIN): usada pelo onboard-portao.php (que entrega a página) e pelo onboard-logo.php
 * (que só deixa trocar a logo quem já entrou). A senha NÃO fica no código: o envio pelo GitHub lê o secret ONBOARD_PIN
 * e grava onboard-config.php no servidor só com o sal e o HMAC-SHA256 da senha. Quem entra recebe um cookie assinado de 30 dias.
 */
declare(strict_types=1);

const ONBOARD_COOKIE = 'ce_onboard';
const ONBOARD_VALIDADE = 2592000; // 30 dias

function onboardConfig(): array {
  static $c = null;
  if ($c !== null) return $c;
  $dir = getenv('ONBOARD_TESTE') ?: dirname(__DIR__); // ONBOARD_TESTE: pasta de teste com o onboard-config.php (só nos testes)
  $a = is_file($dir . '/onboard-config.php') ? include $dir . '/onboard-config.php' : null;
  $sal = is_array($a) ? (string) ($a['sal'] ?? '') : '';
  $hash = is_array($a) ? (string) ($a['hash'] ?? '') : '';
  return $c = ['sal' => $sal, 'hash' => $hash, 'ok' => strlen($sal) >= 16 && (bool) preg_match('/^[a-f0-9]{64}$/', $hash)];
}

function onboardAssinatura(int $expira): string {
  $c = onboardConfig();
  return hash_hmac('sha256', (string) $expira, $c['hash'] . '|' . $c['sal']);
}

function onboardSenhaCerta(string $pin): bool {
  $c = onboardConfig();
  return $c['ok'] && hash_equals($c['hash'], hash_hmac('sha256', preg_replace('/\D/', '', $pin), $c['sal']));
}

function onboardLiberado(): bool {
  if (!onboardConfig()['ok']) return false;
  if (!preg_match('/^(\d{10})\.([a-f0-9]{64})$/', (string) ($_COOKIE[ONBOARD_COOKIE] ?? ''), $m)) return false;
  return (int) $m[1] > time() && hash_equals(onboardAssinatura((int) $m[1]), $m[2]);
}

function onboardLogar(): void {
  $expira = time() + ONBOARD_VALIDADE;
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  setcookie(ONBOARD_COOKIE, $expira . '.' . onboardAssinatura($expira), ['expires' => $expira, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}
