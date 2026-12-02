<?php

namespace App\Services;

/**
 * Akses PPP MikroTik yang dipakai notifikasi Telegram, dibungkus supaya bisa diganti
 * tiruan di tes (app()->instance). Kegagalan koneksi dilempar sebagai \RuntimeException.
 */
class MikrotikPpp
{
  /** @var array<int, array<string, string>> */
  private array $ipAktifCache = [];

  /** @return list<string> username yang sedang tersambung */
  public function aktif(int $idMikrotik): array
  {
    $rows = $this->baca($idMikrotik, '/ppp/active/print');
    $ips = [];
    $names = [];
    foreach ($rows as $r) {
      if (!empty($r['name'])) {
        $names[] = $r['name'];
        if (!empty($r['address'])) {
          $ips[$r['name']] = $r['address'];
        }
      }
    }
    $this->ipAktifCache[$idMikrotik] = $ips;
    return $names;
  }

  /** @return array<string, string> username => IP address sesi aktif terakhir yang dibaca */
  public function aktifIp(int $idMikrotik): array
  {
    return $this->ipAktifCache[$idMikrotik] ?? [];
  }

  /** @return array<string,bool> username => secret dinonaktifkan */
  public function secretNonaktif(int $idMikrotik): array
  {
    $hasil = [];
    foreach ($this->baca($idMikrotik, '/ppp/secret/print') as $r) {
      if (isset($r['name'])) {
        $hasil[$r['name']] = ($r['disabled'] ?? 'false') === 'true';
      }
    }
    return $hasil;
  }

  /** @return list<array{id:string,name:string,on-up:string,on-down:string}> */
  public function profil(int $idMikrotik): array
  {
    return array_map(fn($r) => [
      'id' => $r['.id'], 'name' => $r['name'] ?? '', 'on-up' => $r['on-up'] ?? '', 'on-down' => $r['on-down'] ?? '',
    ], $this->baca($idMikrotik, '/ppp/profile/print'));
  }

  public function setSkripProfil(int $idMikrotik, string $id, string $onUp, string $onDown): void
  {
    try {
      $q = (new \RouterOS\Query('/ppp/profile/set'))->equal('.id', $id)->equal('on-up', $onUp)->equal('on-down', $onDown);
      MikrotikMulti::connectionMikrotik($idMikrotik)->query($q)->read();
    } catch (\Throwable $e) {
      throw new \RuntimeException('Gagal mengubah PPP Profile: ' . $e->getMessage(), 0, $e);
    }
  }

  /** @return array<string,array{rx:int,tx:int}> username => counter byte interface PPPoE aktif */
  public function interfacePpp(int $idMikrotik): array
  {
    $hasil = [];
    foreach ($this->bacaFilter($idMikrotik, '/interface/print', ['type' => 'pppoe-in']) as $r) {
      $nama = $r['name'] ?? '';
      if (preg_match('/^<pppoe-(.+)>$/', $nama, $m)) {
        $hasil[$m[1]] = [
          'rx' => (int) ($r['rx-byte'] ?? 0),
          'tx' => (int) ($r['tx-byte'] ?? 0),
        ];
      }
    }
    return $hasil;
  }

  /** @return list<array{time:string,user:string,uptime:int,in:int,out:int,hash:string}> */
  public function logLoggedOut(int $idMikrotik): array
  {
    $hasil = [];
    foreach ($this->baca($idMikrotik, '/log/print') as $r) {
      $msg = $r['message'] ?? '';
      if (preg_match('/^(\S+)\s+logged out,\s+(\d+)\s+(\d+)\s+(\d+)\s+\d+\s+\d+\b/', $msg, $m)) {
        $time = (string) ($r['time'] ?? '');
        $hasil[] = [
          'time' => $time,
          'user' => $m[1],
          'uptime' => (int) $m[2],
          'in' => (int) $m[3],
          'out' => (int) $m[4],
          'hash' => sha1($time . '|' . $msg),
        ];
      }
    }
    return $hasil;
  }

  private function baca(int $idMikrotik, string $perintah): array
  {
    return $this->bacaFilter($idMikrotik, $perintah, []);
  }

  private function bacaFilter(int $idMikrotik, string $perintah, array $filters): array
  {
    try {
      return MikrotikMulti::commandApi($idMikrotik, $perintah, $filters);
    } catch (\Throwable $e) {
      throw new \RuntimeException('MikroTik tidak terjangkau: ' . $e->getMessage(), 0, $e);
    }
  }
}
