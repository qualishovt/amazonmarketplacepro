<?php
/**
 * IntelliPresta relay — the scheduler registry.
 *
 * A registration is a shop's cron URL and its cron token. The token can
 * trigger a sync on that shop, so this file is a credential store and is
 * treated as one: it lives outside the web root, is written 0600, and this
 * class refuses to operate rather than fall back to a location that might be
 * served. log-archive.php learned that lesson the hard way - its first version
 * fell back to a path that resolved to public_html - and the same rule applies
 * here with more at stake.
 *
 * The file is small (one line of JSON per shop is not needed; the whole map is
 * one document) and written atomically, because schedule-run.php reads it on a
 * five minute cycle while registrations can arrive at any moment.
 *
 * PHP 5.6+ compatible.
 */


/** Until when the cron token may still travel in the address (1 April 2027, UTC). */
if (!defined('IPRESTA_ADDRESS_TOKEN_UNTIL')) {
    define('IPRESTA_ADDRESS_TOKEN_UNTIL', 1806537600);
}

class ScheduleStore
{
    /** @var string */
    protected $path;

    public function __construct()
    {
        $dir = getenv('IPRESTA_SCHEDULE_DIR');
        if (!$dir) {
            $home = getenv('HOME');
            if (!$home) {
                // Cron does not always set HOME. Refusing is the only safe
                // answer: guessing produced a web-served path once already.
                $this->fail('Neither IPRESTA_SCHEDULE_DIR nor HOME is set, so the registry location is unknown.');
            }
            $dir = rtrim($home, '/\\') . '/ipresta-schedule';
        }

        if (preg_match('#(^|/)(public_html|www|htdocs|public)(/|$)#i', str_replace('\\', '/', $dir))) {
            $this->fail('The registry directory is inside a web-served path: ' . $dir);
        }

        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            $this->fail('Could not create the registry directory: ' . $dir);
        }

        $this->path = $dir . '/shops.json';
    }

    /** @return array cron_url => registration */
    public function all()
    {
        if (!is_file($this->path)) {
            return array();
        }
        $raw = file_get_contents($this->path);
        $data = json_decode($raw, true);

        return is_array($data) ? $data : array();
    }

    public function put(array $row)
    {
        $all = $this->all();
        $all[$row['cron_url']] = $row;
        $this->save($all);
    }

    /** @return array|null one registration */
    public function get($cronUrl)
    {
        $all = $this->all();

        return isset($all[$cronUrl]) ? $all[$cronUrl] : null;
    }

    public function remove($cronUrl)
    {
        $all = $this->all();
        unset($all[$cronUrl]);
        $this->save($all);
    }

    protected function save(array $all)
    {
        // Write beside the target and rename, so a reader never sees a
        // half-written registry.
        $tmp = $this->path . '.' . getmypid() . '.tmp';
        if (file_put_contents($tmp, json_encode($all)) === false) {
            $this->fail('Could not write the registry.');
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $this->path)) {
            @unlink($tmp);
            $this->fail('Could not replace the registry.');
        }
        @chmod($this->path, 0600);
    }

    /**
     * Is this an address we are willing to call every five minutes?
     *
     * @return string|null the reason to refuse, or null to accept
     */
    public static function rejectUrl($url)
    {
        $checked = self::check($url);

        return is_array($checked) ? null : $checked;
    }

    /**
     * Check an address and say which machine it is. Done again before every
     * call, and the call goes to exactly the address that was checked (see
     * request()): a name that points elsewhere a moment later changes nothing.
     *
     * @return array|string array(host, ip), or the reason to refuse
     */
    public static function check($url)
    {
        if (preg_match('/[\x00-\x20\x7f-\xff\\\\]/', (string) $url)) {
            return 'That does not look like a URL.';
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return 'That does not look like a URL.';
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'The address must not contain a user name or password.';
        }
        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return 'The shop must use the standard HTTPS port.';
        }
        if (Tools_strtolower($parts['scheme']) !== 'https') {
            // The token travels in the query string on every call.
            return 'The shop must be reachable over HTTPS.';
        }

        $host = Tools_strtolower(trim($parts['host'], '[]'));
        $ips = array();
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
            $ips = @gethostbynamel($host);
            $ips = is_array($ips) ? $ips : array();
            // IPv6 too: one private address among them is enough to refuse.
            foreach ((array) @dns_get_record($host, DNS_AAAA) as $record) {
                if (isset($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
            if (!$ips) {
                return 'That host name does not resolve.';
            }
        }

        foreach ($ips as $ip) {
            // Without this the scheduler would happily make requests into
            // whatever network it happens to sit in, on someone else's
            // instruction.
            if (!self::isPublicIp($ip)) {
                return 'That address is not reachable from the public internet.';
            }
        }

        return array($host, $ips[0]);
    }

    /**
     * @param string $ip
     * @return bool
     */
    public static function isPublicIp($ip)
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        $v4 = array('0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
            '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
            '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4');
        if (strlen($bin) === 4) {
            foreach ($v4 as $range) {
                if (self::inRange($bin, $range)) {
                    return false;
                }
            }

            return true;
        }
        // Only global unicast, without the parts of it that carry an IPv4
        // address inside (6to4, Teredo), documentation and benchmarking.
        if (!self::inRange($bin, '2000::/3')) {
            return false;
        }
        foreach (array('2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20') as $range) {
            if (self::inRange($bin, $range)) {
                return false;
            }
        }

        return true;
    }

    private static function inRange($bin, $range)
    {
        list($net, $bits) = explode('/', $range);
        $net = inet_pton($net);
        $full = (int) ($bits / 8);
        if (substr($bin, 0, $full) !== substr($net, 0, $full)) {
            return false;
        }
        $rest = $bits % 8;

        return $rest === 0 || (ord($bin[$full]) >> (8 - $rest)) === (ord($net[$full]) >> (8 - $rest));
    }

    /**
     * Call a shop's cron address. The token travels in a header, where access
     * logs do not record it. Modules before 1.7.0 do not read the header and
     * answer 403; until 1 April 2027 they are asked again with the token in
     * the address. After that, such shops have to update the module.
     *
     * @param string $url
     * @param string $token
     * @param array  $params  query parameters, e.g. action
     * @param int    $timeout
     * @return array array(body|false, HTTP status, error)
     */
    public static function request($url, $token, array $params, $timeout)
    {
        $checked = self::check($url);
        if (!is_array($checked)) {
            return array(false, 0, $checked);
        }
        $sep = strpos($url, '?') === false ? '?' : '&';
        $answer = self::send($url . $sep . http_build_query($params), $checked,
            array('X-Amzpro-Token: ' . preg_replace('/[^\x21-\x7e]/', '', $token)), $timeout);
        if ($answer[1] === 403 && time() < IPRESTA_ADDRESS_TOKEN_UNTIL) {
            $answer = self::send($url . $sep . http_build_query(array('token' => $token) + $params), $checked, array(), $timeout);
        }

        return $answer;
    }

    private static function send($url, array $checked, array $headers, $timeout)
    {
        list($host, $ip) = $checked;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);   // a redirect could leave the checks behind
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        // The address that was checked, not another lookup of the name.
        curl_setopt($ch, CURLOPT_RESOLVE, array($host . ':443:' . (strpos($ip, ':') === false ? $ip : '[' . $ip . ']')));
        $body = curl_exec($ch);
        $out = array($body, (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), curl_error($ch));
        curl_close($ch);

        return $out;
    }

    protected function fail($message)
    {
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'schedule store: ' . $message . "\n");
            exit(1);
        }
        header('Content-Type: application/json; charset=utf-8', true, 500);
        echo json_encode(array('success' => false, 'error' => 'Scheduler storage error.'));
        exit;
    }
}

/** Small helper so this file needs nothing from PrestaShop. */
function Tools_strtolower($s)
{
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}
