<?php
/**
 * JSON + human report writer for infra checks.
 */
final class HwInfra_Report {
    private string $name;
    private string $overall = HwInfra_Status::PASS;
    /** @var array<string,mixed> */
    private array $checks = [];
    /** @var list<array<string,mixed>> */
    private array $findings = [];
    private float $started;

    public function __construct(string $name) {
        $this->name = $name;
        $this->started = microtime(true);
    }

    public function addCheck(string $key, string $status, string $message = '', array $meta = []): void {
        $this->checks[$key] = array_merge([
            'status' => $status,
            'message' => $message,
        ], $meta);
        $this->overall = HwInfra_Status::worst([$this->overall, $status]);
    }

    public function addFinding(string $severity, string $title, string $detail = ''): void {
        $this->findings[] = [
            'severity' => $severity,
            'title' => $title,
            'detail' => $detail,
        ];
        $this->overall = HwInfra_Status::worst([$this->overall, $severity]);
    }

    /** @return array<string,mixed> */
    public function toArray(): array {
        return [
            'automation_name' => $this->name,
            'timestamp' => gmdate('c'),
            'duration_ms' => (int) round((microtime(true) - $this->started) * 1000),
            'overall_status' => $this->overall,
            'checks' => $this->checks,
            'findings' => $this->findings,
        ];
    }

    public function overall(): string {
        return $this->overall;
    }

    public function write(string $reports_dir, string $basename): string {
        if (!is_dir($reports_dir)) {
            mkdir($reports_dir, 0775, true);
        }
        $json_path = rtrim($reports_dir, '/\\') . DIRECTORY_SEPARATOR . $basename . '.json';
        $txt_path = rtrim($reports_dir, '/\\') . DIRECTORY_SEPARATOR . $basename . '.txt';
        $data = $this->toArray();
        file_put_contents($json_path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        file_put_contents($txt_path, $this->toHuman($data));
        return $json_path;
    }

    /** @param array<string,mixed> $data */
    public function toHuman(array $data): string {
        $lines = [];
        $lines[] = str_repeat('=', 48);
        $lines[] = '  ' . strtoupper((string) $data['automation_name']);
        $lines[] = str_repeat('=', 48);
        $lines[] = 'Overall: ' . strtoupper((string) $data['overall_status']);
        $lines[] = '';
        foreach ($data['checks'] as $key => $check) {
            $status = strtoupper((string) ($check['status'] ?? ''));
            $msg = (string) ($check['message'] ?? '');
            $lines[] = sprintf('[%s] %s%s', $status, $key, $msg !== '' ? ' — ' . $msg : '');
        }
        if (!empty($data['findings'])) {
            $lines[] = '';
            $lines[] = 'Findings:';
            foreach ($data['findings'] as $f) {
                $lines[] = sprintf(
                    '  - (%s) %s%s',
                    $f['severity'],
                    $f['title'],
                    $f['detail'] !== '' ? ': ' . $f['detail'] : ''
                );
            }
        }
        $lines[] = '';
        return implode("\n", $lines);
    }

    public function printHuman(): void {
        echo $this->toHuman($this->toArray());
    }
}
