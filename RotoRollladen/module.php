<?php

declare(strict_types=1);

/**
 * Ein Roto-Funkrollladen an einem Mediola-Gateway.
 *
 * Der Rollladen meldet nichts zurück. Die Position ist deshalb immer aus Befehl und Fahrzeit gerechnet:
 * 0 = offen, 100 = zu. Zwischenstellungen fahren erst ganz hoch, dann die anteilige Zeit runter.
 */
class RotoRollladen extends IPSModule
{
    private const UP = '01';
    private const DOWN = '00';
    private const STOP = '02';

    // Werte des Profils ~ShutterMoveStop
    private const MOVE_OPEN = 0;
    private const MOVE_STOP = 2;
    private const MOVE_CLOSE = 4;

    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyString('Host', '');
        $this->RegisterPropertyString('Address', '');
        $this->RegisterPropertyFloat('TimeUp', 20);
        $this->RegisterPropertyFloat('TimeDown', 15);
        $this->RegisterPropertyBoolean('Swap', false);
        $this->RegisterTimer('Step', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'Step\', 0);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $this->RegisterVariableInteger('Move', 'Fahren', '~ShutterMoveStop', 1);
        $this->RegisterVariableInteger('Position', 'Position', '~Shutter', 2);
        $this->EnableAction('Move');
        $this->EnableAction('Position');

        $ok = $this->validHost() && preg_match('/^[0-9A-Fa-f]{8}$/', $this->address());
        $this->SetStatus($ok ? 102 : 104);
    }

    public function RequestAction($Ident, $Value)
    {
        // Bedienung und Timer dürfen sich nicht überholen, sonst stoppt ein alter Timer eine neue Fahrt
        $lock = 'ROTO_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 15000)) {
            throw new Exception('Rollladen ist noch mit dem letzten Befehl beschäftigt');
        }
        try {
            switch ($Ident) {
                case 'Step':
                    $this->step();
                    break;
                case 'Position':
                    $this->moveTo((int) $Value);
                    break;
                case 'Move':
                    if (!in_array((int) $Value, [self::MOVE_OPEN, self::MOVE_STOP, self::MOVE_CLOSE], true)) {
                        throw new Exception('Wert ' . $Value . ' ist für "Move" nicht erlaubt');
                    }
                    if ((int) $Value === self::MOVE_STOP) {
                        $this->stop();
                    } else {
                        $this->moveTo((int) $Value === self::MOVE_OPEN ? 0 : 100);
                    }
                    break;
                default:
                    throw new Exception('Unbekannte Aktion: ' . $Ident);
            }
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    /** Listet die Rollläden auf, die das Gateway kennt. */
    public function Search(): string
    {
        if (!$this->validHost()) {
            return 'Bitte zuerst die Adresse des Gateways eintragen und übernehmen.';
        }
        $answer = $this->request('XC_FNC=getstates');
        if ($answer === null) {
            return 'Das Gateway antwortet nicht oder lehnt die Abfrage ab.';
        }
        $found = [];
        // Je nach Gateway kommt {XC_SUC}[...] oder {"XC_SUC":[...]}
        if (preg_match('/\[.*\]/s', $answer, $m)) {
            foreach (json_decode($m[0], true) ?? [] as $device) {
                if (($device['type'] ?? '') === 'BK') {
                    $adr = (string) ($device['adr'] ?? '');
                    $found[] = strlen($adr) === 6 ? '01' . $adr : $adr;
                }
            }
        }
        return $found ? "Gefundene Rollladen-IDs:\n" . implode("\n", $found) : 'Das Gateway kennt keine passenden Rollläden (Typ BK).';
    }

    private function moveTo(int $target): void
    {
        if ($target < 0 || $target > 100) {
            throw new Exception('Position muss zwischen 0 und 100 liegen');
        }
        $from = $this->estimate();
        $down = $target === 100;
        if (!$this->send($down ? self::DOWN : self::UP)) {
            throw new Exception('Das Mediola-Gateway hat den Befehl nicht angenommen');
        }
        $between = $target > 0 && !$down;
        $this->remember($down, $from, $between ? $target : null);
        // 1 s Reserve, damit der Rollladen sicher oben ist, bevor die Zeit nach unten zählt
        $this->SetTimerInterval('Step', $between ? (int) (($this->ReadPropertyFloat('TimeUp') + 1) * 1000) : 0);
        $this->SetValue('Move', $down ? self::MOVE_CLOSE : self::MOVE_OPEN);
        $this->SetValue('Position', $target);
    }

    /** Timer: erst oben angekommen (runter fahren), dann Zielstellung erreicht (stoppen). */
    private function step(): void
    {
        $this->SetTimerInterval('Step', 0);
        $run = $this->run();
        if (!isset($run['target'])) {
            return;
        }
        if (!$run['down']) {
            if (!$this->send(self::DOWN)) {
                $this->SetBuffer('Run', '');
                $this->SetValue('Position', 0);
                return;
            }
            $this->remember(true, 0, $run['target']);
            $this->SetTimerInterval('Step', max(1, (int) ($this->ReadPropertyFloat('TimeDown') * 10 * $run['target'])));
            $this->SetValue('Move', self::MOVE_CLOSE);
            return;
        }
        $this->SetBuffer('Run', '');
        if ($this->send(self::STOP) || $this->send(self::STOP)) {
            $this->SetValue('Move', self::MOVE_STOP);
        } else {
            // Ohne Stopp fährt der Rollladen bis ganz unten weiter
            $this->SetValue('Position', 100);
        }
    }

    private function stop(): void
    {
        if (!$this->send(self::STOP)) {
            throw new Exception('Das Mediola-Gateway hat den Befehl nicht angenommen');
        }
        $this->SetTimerInterval('Step', 0);
        $position = $this->estimate();
        $this->SetBuffer('Run', '');
        $this->SetValue('Move', self::MOVE_STOP);
        $this->SetValue('Position', $position);
    }

    private function run(): array
    {
        return json_decode($this->GetBuffer('Run'), true) ?? [];
    }

    private function remember(bool $down, int $from, ?int $target): void
    {
        $this->SetBuffer('Run', json_encode(['down' => $down, 'from' => $from, 'since' => microtime(true), 'target' => $target]));
    }

    /** Aus der Fahrzeit geschätzte Stellung in diesem Moment. */
    private function estimate(): int
    {
        $run = $this->run();
        if (!$run) {
            return (int) $this->GetValue('Position');
        }
        $way = (microtime(true) - $run['since']) / $this->ReadPropertyFloat($run['down'] ? 'TimeDown' : 'TimeUp') * 100;
        return (int) round(max(0, min(100, $run['from'] + ($run['down'] ? $way : -$way))));
    }

    private function address(): string
    {
        return strtoupper(trim($this->ReadPropertyString('Address')));
    }

    private function validHost(): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9.-]+(:[0-9]+)?$/', trim($this->ReadPropertyString('Host')));
    }

    private function send(string $command): bool
    {
        if ($this->GetStatus() !== 102) {
            throw new Exception('Bitte zuerst Gateway-Adresse und Rollladen-ID eintragen');
        }
        if ($this->ReadPropertyBoolean('Swap') && $command !== self::STOP) {
            $command = $command === self::UP ? self::DOWN : self::UP;
        }
        return $this->request('XC_FNC=SendSC&type=BK&data=01' . $this->address() . $command) !== null;
    }

    /** Antwort des Gateways, null bei Fehler. */
    private function request(string $query): ?string
    {
        $host = trim($this->ReadPropertyString('Host'));
        // Mehrere Rollläden am selben Gateway: Befehle nacheinander senden
        $lock = 'ROTO_' . $host;
        if (!IPS_SemaphoreEnter($lock, 10000)) {
            $this->LogMessage('Mediola-Gateway ist belegt (' . $query . ')', KL_WARNING);
            return null;
        }
        try {
            $answer = @file_get_contents('http://' . $host . '/cmd?' . $query, false, stream_context_create(['http' => ['timeout' => 3]]));
        } finally {
            IPS_SemaphoreLeave($lock);
        }
        $this->SendDebug($query, $answer === false ? 'keine Antwort' : $answer, 0);
        if ($answer === false || strpos($answer, 'XC_ERR') !== false) {
            $this->LogMessage('Mediola-Gateway: ' . ($answer === false ? 'keine Antwort' : $answer) . ' (' . $query . ')', KL_WARNING);
            return null;
        }
        return $answer;
    }
}
