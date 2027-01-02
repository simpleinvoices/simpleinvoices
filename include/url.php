<?php

/** The address of this installation. */

/**
 * Whether the original client request used HTTPS (works behind reverse proxies
 * that terminate TLS and set X-Forwarded-Proto / Forwarded).
 *
 * Pangolin (Traefik-based) may send X-Forwarded-Proto: wss for WebSocket upgrades;
 * that is treated as HTTPS here so invoice/CSS absolute URLs use https://.
 *
 * Configure your proxy to set these from the edge connection only; do not forward
 * client-supplied X-Forwarded-* from untrusted peers.
 */
function si_request_is_https(): bool
{
	if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
		return true;
	}
	if (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443') {
		return true;
	}
	$xfProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
	if (is_string($xfProto) && $xfProto !== '') {
		$first = strtolower(trim(explode(',', $xfProto)[0]));
		// https: normal reverse proxies. wss: some stacks (e.g. Traefik behind Pangolin)
		// send the WebSocket scheme; treat as TLS-terminated HTTPS for absolute URLs.
		if ($first === 'https' || $first === 'wss') {
			return true;
		}
	}
	$forwarded = $_SERVER['HTTP_FORWARDED'] ?? '';
	if (is_string($forwarded) && preg_match('/\bproto=(https|wss)\b/i', $forwarded)) {
		return true;
	}
	return false;
}

/**
 * Host for absolute URLs (public host when behind a reverse proxy).
 */
function si_request_public_http_host(): string
{
	$xfHost = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? '';
	if (is_string($xfHost) && $xfHost !== '') {
		$first = trim(explode(',', $xfHost)[0]);
		if ($first !== '') {
			return $first;
		}
	}
	return (string) ($_SERVER['HTTP_HOST'] ?? '');
}

function getURL()
{
	global $config;

	$port = "";
	$dir = dirname($_SERVER['PHP_SELF'] ?? '');
	//remove incorrect slashes for WinXP etc.
 $dir = str_replace('\\','',$dir);

	$_SERVER['FULL_URL'] = si_request_is_https() ? 'https://' : 'http://';

	$host = si_request_public_http_host();
	$_SERVER['FULL_URL'] .= $config->authentication->http . $host . $dir;

	return $_SERVER['FULL_URL'];

}
