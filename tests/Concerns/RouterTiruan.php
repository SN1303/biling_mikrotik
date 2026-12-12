<?php

namespace Tests\Concerns;

/**
 * Client RouterOS tiruan (tanpa jaringan). Kelas pemakai mendapat salinan statis $perintah sendiri:
 * perintah yang diterima router dicatat di situ dan harus di-reset di setUp().
 */
trait RouterTiruan
{
  /** Perintah yang diterima router tiruan: [endpoint, atribut] */
  public static array $perintah = [];

  /** Pasang Client RouterOS tiruan untuk router $idMikrotik: jawaban per endpoint, tanpa jaringan. */
  protected function routerTiruan(int $idMikrotik, array $jawaban): void
  {
    $client = new class($jawaban, static::class) extends \RouterOS\Client {
      private string $endpoint = '';
      private $socket;
      public function __construct(private array $jawaban, private string $kelas) { $this->socket = fopen('php://memory', 'r'); }
      public function getSocket() { return $this->socket; }
      public function query($endpoint, ?array $where = null, ?string $operations = null, ?string $tag = null): \RouterOS\Interfaces\ClientInterface
      {
        $this->endpoint = $endpoint instanceof \RouterOS\Query ? (string) $endpoint->getEndpoint() : (string) $endpoint;
        $kelas = $this->kelas;
        $kelas::$perintah[] = [$this->endpoint, $endpoint instanceof \RouterOS\Query ? $endpoint->getAttributes() : []];
        return $this;
      }
      public function read(bool $parse = true, array $options = []) { return $this->jawaban[$this->endpoint] ?? []; }
    };
    $prop = new \ReflectionProperty(\App\Services\MikrotikMulti::class, 'clients');
    $prop->setValue(null, [$idMikrotik => $client]);
  }
}
