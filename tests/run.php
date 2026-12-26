<?php

declare(strict_types=1);

// Selbsttest ohne Symcon gegen ein nachgestelltes Gateway: php tests/run.php
error_reporting(E_ALL);

const KL_WARNING = 1;
$locks = [];
function IPS_SemaphoreEnter($n, $ms) {
    if (isset($GLOBALS['locks'][$n])) {
        throw new Exception("Semaphore $n doppelt");
    }
    return $GLOBALS['locks'][$n] = true;
}
function IPS_SemaphoreLeave($n) { unset($GLOBALS['locks'][$n]); }

class IPSModule
{
    public int $InstanceID = 1;
    public array $props = [], $buffers = [], $vars = [], $timers = [], $log = [];
    public int $status = 0;
    public function Create() {}
    public function ApplyChanges() {}
    protected function RegisterPropertyString($n, $d) { $this->props += [$n => $d]; }
    protected function RegisterPropertyFloat($n, $d) { $this->props += [$n => (float) $d]; }
    protected function RegisterPropertyBoolean($n, $d) { $this->props += [$n => $d]; }
    protected function ReadPropertyString($n) { return $this->props[$n]; }
    protected function ReadPropertyFloat($n) { return $this->props[$n]; }
    protected function ReadPropertyBoolean($n) { return $this->props[$n]; }
    protected function SetBuffer($n, $v) { $this->buffers[$n] = $v; }
    protected function GetBuffer($n) { return $this->buffers[$n] ?? ''; }
    protected function RegisterTimer($n, $i, $s) { $this->timers[$n] = $i; }
    protected function SetTimerInterval($n, $i) { $this->timers[$n] = $i; }
    protected function SetStatus($s) { $this->status = $s; }
    protected function GetStatus() { return $this->status; }
    protected function SendDebug($a, $b, $c) {}
    protected function LogMessage($m, $t) { $this->log[] = $m; }
    protected function RegisterVariableInteger($i, $n, $p, $o) { $this->vars += [$i => 0]; }
    protected function EnableAction($i) {}
    protected function GetValue($i) { return $this->vars[$i]; }
    protected function SetValue($i, $v) { $this->vars[$i] = $v; }
}
require __DIR__ . '/../RotoRollladen/module.php';

$dir = sys_get_temp_dir() . '/roto_' . getmypid();
mkdir($dir);
$port = 18000 + getmypid() % 1000;
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/gateway.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['ROTO_TEST_DIR' => $dir]);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}
@unlink("$dir/log");

$fails = 0;
$total = 0;
function check(bool $ok, string $name): void
{
    $GLOBALS['total']++;
    if (!$ok) {
        $GLOBALS['fails']++;
        echo "FEHLER: $name\n";
    }
}
/** Seit dem letzten Aufruf gesendete Befehle (letzte zwei Zeichen). */
function sent(): array
{
    $lines = @file($GLOBALS['dir'] . '/log', FILE_IGNORE_NEW_LINES) ?: [];
    @unlink($GLOBALS['dir'] . '/log');
    return array_map(static fn ($l) => substr($l, -2), $lines);
}
function throws(callable $f): bool
{
    try {
        $f();
    } catch (Exception $e) {
        return true;
    }
    return false;
}
function shutter(array $props = []): RotoRollladen
{
    $r = new RotoRollladen();
    $r->Create();
    $r->props = $props + ['Host' => '127.0.0.1:' . $GLOBALS['port'], 'Address' => '01abcdef', 'TimeUp' => 1.0, 'TimeDown' => 1.0] + $r->props;
    $r->ApplyChanges();
    return $r;
}

$r = shutter();
check($r->status === 102, 'eingerichtet');
$r->RequestAction('Move', 4);
check(str_ends_with(file("$dir/log", FILE_IGNORE_NEW_LINES)[0], ' /cmd?XC_FNC=SendSC&type=BK&data=0101ABCDEF00'), 'Befehl wie im Skript');
check(sent() === ['00'] && $r->vars['Position'] === 100 && $r->timers['Step'] === 0, 'runter');
$r->RequestAction('Position', 0);
check(sent() === ['01'] && $r->vars === ['Move' => 0, 'Position' => 0], 'hoch');

// Zwischenstellung: hoch, warten, runter, stoppen
$r->RequestAction('Position', 70);
check(sent() === ['01'] && $r->timers['Step'] === 2000 && $r->vars['Position'] === 70, '70 %: erst hoch');
$r->RequestAction('Step', 0);
check(sent() === ['00'] && $r->timers['Step'] === 700, '70 %: anteilig runter');
$r->RequestAction('Step', 0);
check(sent() === ['02'] && $r->timers['Step'] === 0 && $r->vars === ['Move' => 2, 'Position' => 70], '70 %: gestoppt');
$r->RequestAction('Step', 0);
check(sent() === [], 'verspäteter Timer tut nichts');

// Stopp mitten in der Fahrt schätzt die Stellung
$r = shutter();
$r->RequestAction('Position', 100);
usleep(400000);
$r->RequestAction('Move', 2);
check(sent() === ['00', '02'] && abs($r->vars['Position'] - 40) <= 8, 'Stopp nach 40 %, ist ' . $r->vars['Position']);
$r->RequestAction('Move', 0);
usleep(200000);
$r->RequestAction('Move', 2);
check(sent() === ['01', '02'] && abs($r->vars['Position'] - 20) <= 10, 'Stopp auf dem Rückweg, ist ' . $r->vars['Position']);

// Neuer Befehl löst eine laufende Zwischenfahrt ab
$r->RequestAction('Position', 50);
$r->RequestAction('Move', 4);
check($r->timers['Step'] === 0, 'Timer gelöscht');
sent();
$r->RequestAction('Step', 0);
check(sent() === [] && $r->vars['Position'] === 100, 'alte Zwischenfahrt ist abgelöst');

$r = shutter(['Swap' => true]);
$r->RequestAction('Move', 0);
$r->RequestAction('Move', 2);
check(sent() === ['00', '02'], 'vertauschte Richtung');

check(str_ends_with($r->Search(), ":\n01123456"), 'Suche');
touch("$dir/old");
check(str_ends_with($r->Search(), ":\n01123456"), 'Suche, altes Antwortformat');
unlink("$dir/old");
sent();

// Gateway lehnt ab
$r = shutter();
$r->RequestAction('Position', 30);
touch("$dir/fail");
$r->RequestAction('Step', 0);
check($r->vars['Position'] === 0 && $r->timers['Step'] === 0, 'runter abgelehnt: bleibt oben');
unlink("$dir/fail");
$r->RequestAction('Position', 30);
$r->RequestAction('Step', 0);
touch("$dir/fail");
sent();
$r->RequestAction('Step', 0);
check(sent() === ['02', '02'] && $r->vars['Position'] === 100, 'Stopp abgelehnt: fährt ganz zu');
check(throws(fn () => $r->RequestAction('Move', 0)) && $r->vars['Position'] === 100 && $r->log !== [], 'Fehler wird gemeldet');
check($locks === [], 'Sperren wieder frei');
unlink("$dir/fail");
sent();

check(throws(fn () => $r->RequestAction('Position', 101)) && throws(fn () => $r->RequestAction('Move', 1)) && sent() === [], 'ungültige Werte');
$r = shutter(['Address' => '01ABC&x=']);
check($r->status === 104 && throws(fn () => $r->RequestAction('Move', 0)) && sent() === [], 'ungültige ID');
$r = shutter(['Host' => '127.0.0.1:1']);
check(throws(fn () => $r->RequestAction('Move', 0)), 'Gateway nicht erreichbar');

proc_terminate($server);
@unlink("$dir/log");
rmdir($dir);
echo $fails === 0 ? "OK, $total Prüfungen\n" : "$fails von $total Prüfungen fehlgeschlagen\n";
exit($fails === 0 ? 0 : 1);
