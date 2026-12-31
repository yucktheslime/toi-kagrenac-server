<?php
// Best-effort deterministic privacy controls, not a general PII classifier.
const TOI_SENSITIVE_MASK = '[REDACTED]';
function toi_configured_secrets(array $config): void
{
    $secrets = [];
    $walk = function (array $v) use (&$walk, &$secrets): void {
        foreach ($v as $k => $value) {
            if (is_array($value)) $walk($value);
            elseif (is_string($value) && strlen($value) >= 8 && preg_match('/^(?:api_key|token|password|passwd|secret|access_token|refresh_token)$/i', (string)$k)) $secrets[] = $value;
        }
    };
    $walk($config);
    $GLOBALS['toi_configured_secrets'] = $secrets;
}
function toi_redact(string $text): string
{
    foreach ($GLOBALS['toi_configured_secrets'] ?? [] as $secret) $text = str_replace($secret, TOI_SENSITIVE_MASK, $text);
    $patterns = [
        '~-----BEGIN [A-Z0-9 ]{0,30}PRIVATE KEY-----.*?(?:-----END [A-Z0-9 ]{0,30}PRIVATE KEY-----|$)~is',
        '~\b(?:sk-(?:proj-|ant-)?[a-z0-9_-]{16,}|gh[pousr]_[a-z0-9]{20,}|github_pat_[a-z0-9_]{20,}|xox[baprs]-[a-z0-9-]{16,}|(?:AKIA|ASIA)[A-Z0-9]{16})\b~i',
        '~\bBearer\s+[a-z0-9._+/-]{12,}={0,2}~i',
        '~\b[a-z0-9.!#$%&\'*+/=?^_`{|}-]{1,64}@[a-z0-9-]{1,63}(?:\.[a-z0-9-]{1,63}){1,5}\b~i',
        '~(?<!\d)\d{3}-\d{2}-\d{4}(?!\d)~',
        '~(?<!\d)(?:\+1[ .-]?)?(?:\(\d{3}\)[ .-]?|\d{3}[ .-])\d{3}[ .-]\d{4}(?!\d)~',
        '~\b(?:passphrase|seed phrase|recovery phrase)\s*(?:[:=]|\bis\b)\s*[^\r\n;]{1,512}~i',
        '~\b(?:password|passwd|passphrase|api[ _-]?key|access[ _-]?token|refresh[ _-]?token|secret[ _-]?key|kagrenac[ _-]?token|authorization|ssn|social security number|account number|routing number|card number|pin)\s*(?:[:=]|\bis\b)\s*(?:"[^"\r\n]{1,256}"|\'[^\'\r\n]{1,256}\'|[^\s,;]{1,256})~i'
    ];
    $text = preg_replace_callback('~(?<![\d-])(?:\d[ -]?){12,18}\d(?![\d-])~', function($m) {
        $digits = str_replace([' ', '-'], '', $m[0]);
        if (strlen($digits)<13 || strlen($digits)>19 || count(array_unique(str_split($digits)))<2) return $m[0];
        $sum=0; $double=false;
        for($i=strlen($digits)-1;$i>=0;$i--){$n=(int)$digits[$i];if($double){$n*=2;if($n>9)$n-=9;}$sum+=$n;$double=!$double;}
        return $sum%10===0 ? TOI_SENSITIVE_MASK : $m[0];
    }, $text) ?? TOI_SENSITIVE_MASK;
    foreach ($patterns as $p) $text = preg_replace($p, TOI_SENSITIVE_MASK, $text) ?? TOI_SENSITIVE_MASK;
    return $text;
}
function toi_secure_service_url(string $url): bool
{
    $p = parse_url($url);
    if (!is_array($p) || !isset($p['scheme'],$p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['fragment'])) return false;
    if (isset($p['query']) && preg_match('/(?:^|&)(?:key|api_key|token|access_token|password|secret|authorization)=/i', $p['query'])) return false;
    $scheme=strtolower($p['scheme']); $host=strtolower(trim($p['host'],'[]'));
    if ($scheme==='https') return true;
    if ($scheme!=='http') return false;
    if ($host==='localhost') return true;
    $allowed=array_map('strtolower',array_map('trim',explode(',',getenv('TOI_TRUSTED_HTTP_HOSTS') ?: '')));
    if (in_array($host,$allowed,true)) return true;
    if (!filter_var($host,FILTER_VALIDATE_IP)) return false;
    if (filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)===false) return true;
    // Local Tailscale CGNAT range.
    $parts=explode('.',$host);
    return count($parts)===4 && (int)$parts[0]===100 && (int)$parts[1]>=64 && (int)$parts[1]<=127;
}

// The dashboard is a different trust boundary from the bearer-authenticated game API.
// Direct connections must come from loopback; proxied connections additionally require
// explicit opt-in and an exact trusted peer address. Proxy headers are not authentication.
function toi_dashboard_allowed(string $remote, bool $proxied, array $config = []): bool
{
    $loopback = in_array($remote, ['127.0.0.1','::1','::ffff:127.0.0.1'], true);
    if (!$proxied) return $loopback;
    if (empty($config['dashboard_allow_proxied'])) return false;
    $trusted = $config['dashboard_trusted_proxies'] ?? ['127.0.0.1','::1','::ffff:127.0.0.1'];
    return is_array($trusted) && in_array($remote, $trusted, true);
}
