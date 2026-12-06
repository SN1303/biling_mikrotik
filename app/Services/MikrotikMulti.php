<?php

/**
 * UserController
 * Dev       : CODETEAM @mryes
 * Aplikasi  : Aplikasi Billing RTRW NET
 * Location  : Way Jepara Lampung Timur
 * @author mryes way jepara <mryes2210@gmail.com>
 */

namespace App\Services;

use App\Models\Lamtim_mikrotik;
use App\Models\Lamtim_user_mikrotik_details;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use \RouterOS\Client;
use \RouterOS\Query;

class MikrotikMulti
{
  /** @var array<int|string, Client> */
  private static array $clients = [];

  /**
   * Reset koneksi Client yang di-cache dalam proses saat ini.
   */
  public static function resetConnection($idMikrotik = null): void
  {
    if ($idMikrotik === null) {
      self::$clients = [];
      return;
    }

    unset(self::$clients[$idMikrotik]);
  }

  /**
   * 18-11-2023
   * function koneksi api mikrotik berdasrakan yang di pilih
   * karena multi mikrotik
   */
  public static function connectionMikrotik($idMikrotik)
  {
    if (isset(self::$clients[$idMikrotik])) {
      $socket = self::$clients[$idMikrotik]->getSocket();
      if (is_resource($socket) && !feof($socket)) {
        return self::$clients[$idMikrotik];
      }
      unset(self::$clients[$idMikrotik]);
    }

    $db = Lamtim_mikrotik::find($idMikrotik);
    if (!$db) {
      throw new \RuntimeException("MikroTik #{$idMikrotik} tidak ditemukan.");
    }

    $client = new Client([
      'host'     => $db->ip,
      'user'     => $db->username,
      'pass'     => $db->password,
      'port'     => $db->port,
      // Gagal cepat kalau router tidak reachable, supaya tidak melebihi
      // max_execution_time PHP (30s) dan bisa ditangkap try/catch dengan rapi.
      // Default library: timeout 10s x 10 attempts = bisa sampai ~110s.
      'timeout'        => 5,
      'attempts'       => 2,
      // Default socket_timeout 30s nyaris sama dengan max_execution_time (30s)
      // server, jadi kalau router lambat merespon, PHP fatal-timeout duluan
      // sebelum StreamException sempat ditangkap try/catch. Turunkan ke 10s.
      'socket_timeout' => 10,
    ]);

    return self::$clients[$idMikrotik] = $client;
  }

  /**
   * Menjalankan perintah API Mikrotik secara dinamis berdasarkan ID Mikrotik dan command yang diberikan.
   *
   * @param int $idMikrotik  ID Mikrotik yang terdaftar dalam database (misalnya `lamtim_mikrotik.id`)
   * @param string $command  Perintah API RouterOS (misal: '/ppp/secret/print', '/ip/address/print', dll.)
   * @param array $filters   (Opsional) Filter tambahan berupa key-value, seperti ['service' => 'pppoe']
   *
   * @return array           Hasil respon dari Mikrotik dalam bentuk array
   *
   * @example
   * // Ambil semua PPP user
   * MikrotikMulti::commandApi(1, '/ppp/secret/print');
   *
   * // Ambil hanya PPPoE user
   * MikrotikMulti::commandApi(1, '/ppp/secret/print', ['service' => 'pppoe']);
   *
   * // Ambil IP address untuk ether1
   * MikrotikMulti::commandApi(1, '/ip/address/print', ['interface' => 'ether1']);
   */
  public static function commandApi($idMikrotik, string $command, array $filters = [])
  {
    $client = self::connectionMikrotik($idMikrotik);
    $query  = new Query($command);

    foreach ($filters as $key => $value) {
      $query->where($key, $value);
    }

    try {
      return $client->query($query)->read();
    } catch (\Throwable $e) {
      self::resetConnection($idMikrotik);
      throw $e;
    }
  }

  public static function commandApi2($idMikrotik, string $command, array $filters = [])
  {
    try {
      $client = self::connectionMikrotik($idMikrotik);
      $query  = new Query($command);

      foreach ($filters as $key => $value) {
        if (isset($value) && trim($value) !== '') {
          $query->equal($key, $value); // GANTI from where() to equal()
        }
      }

      Log::debug('Perintah ke Mikrotik:', [
        'command' => $command,
        'filters' => self::redaksi($filters)
      ]);

      return $client->query($query)->read();
    } catch (\Exception $e) {
      self::resetConnection($idMikrotik);

      Log::error('Gagal menjalankan command API Mikrotik.', [
        'command' => $command,
        'filters' => self::redaksi($filters),
        'message' => $e->getMessage(),
      ]);

      return null;
    }
  }

  /** Samarkan nilai rahasia (password/pass/secret) sebelum masuk log */
  private static function redaksi(array $filters): array
  {
    foreach ($filters as $key => $value) {
      if (in_array(strtolower((string) $key), ['password', 'pass', 'secret'], true)) {
        $filters[$key] = '***';
      }
    }
    return $filters;
  }
}
