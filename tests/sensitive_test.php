<?php
require_once __DIR__ . '/../lib/sensitive.php';
toi_configured_secrets(['token'=>'arbitrary-configured-token-123','llm'=>['api_key'=>'dummy-api-key-001']]);
$bad=['password is demo-only','API key: pretend-secret','sk-proj-abcdefghijklmnopqrstuvwxyz012345','Bearer abcdefghijklmnop','alice@example.test','123-45-6789','(317) 555-0101','4111 1111 1111 1111','arbitrary-configured-token-123','dummy-api-key-001'];
foreach($bad as $i=>$s) {
    if(!str_contains(toi_redact($s),TOI_SENSITIVE_MASK) || toi_redact($s)===$s) throw new RuntimeException('sensitive case '.$i.' failed');
}
foreach(['Take a sword to x=123 y=64 z=-45','Good morning, can you farm?','5000000 magicules','Use minecraft:iron_sword'] as $i=>$s) {
    if(toi_redact($s)!==$s) throw new RuntimeException('normal case '.$i.' failed');
}
foreach(['http://example.test/v1','https://user:pass@example.test/v1','ftp://example.test'] as $s) if(toi_secure_service_url($s)) throw new RuntimeException('unsafe URL accepted');
foreach(['http://127.0.0.1:8024','http://192.168.1.4:11434','https://example.test/v1'] as $s) if(!toi_secure_service_url($s)) throw new RuntimeException('safe URL rejected');
if (!toi_dashboard_allowed('127.0.0.1', false)) throw new RuntimeException('local dashboard denied');
if (toi_dashboard_allowed('203.0.113.10', false) || toi_dashboard_allowed('127.0.0.1', true)) throw new RuntimeException('untrusted dashboard allowed');
if (!toi_dashboard_allowed('127.0.0.1', true, ['dashboard_allow_proxied'=>true])) throw new RuntimeException('trusted proxy denied');
if (toi_dashboard_allowed('203.0.113.10', true, ['dashboard_allow_proxied'=>true])) throw new RuntimeException('spoofable proxy allowed');
if (str_contains(toi_redact('card number: 4111 1111 1111 1111'),'1111') || str_contains(toi_redact('passphrase is red green blue'),'green')) throw new RuntimeException('partial sensitive field survived');
if (toi_secure_service_url('https://example.test/v1?token=demo')) throw new RuntimeException('credential URL allowed');
echo "PASS sensitive text, endpoint and dashboard protections\n";
