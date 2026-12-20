<?php

namespace App\Services;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * "Test connection" for an Amazon S3 bucket. Runs independent checks and says in plain words what is wrong and how to fix it.
 * Each result: id, label, status (ok | fail | warn | skip | info), ok (true | false | null), message, fix.
 * Nothing here ever puts the key or the secret in a message.
 */
class S3Check
{
    /** Overridable so tests can hand in a client that talks to a fake instead of AWS. */
    public function makeClient(array $c): S3Client
    {
        $args = [
            'version' => 'latest',
            'region' => $c['region'],
            'credentials' => ['key' => $c['key'], 'secret' => $c['secret']],
            'http' => ['connect_timeout' => 5, 'timeout' => 15],
            'retries' => 0,
        ];
        if (!empty($c['endpoint'])) $args['endpoint'] = $c['endpoint'];
        if (!empty($c['path_style'])) $args['use_path_style_endpoint'] = true;
        return new S3Client($args);
    }

    private function row(string $id, string $label, string $status, string $message, string $fix = ''): array
    {
        return ['id' => $id, 'label' => $label, 'status' => $status, 'ok' => $status === 'skip' ? null : $status !== 'fail', 'message' => $message, 'fix' => $fix];
    }

    private static function code(\Throwable $e): string
    {
        return $e instanceof AwsException ? (string) $e->getAwsErrorCode() : '';
    }

    private static function status(\Throwable $e): int
    {
        return $e instanceof AwsException && $e->getResponse() ? (int) $e->getResponse()->getStatusCode() : 0;
    }

    private static function bucketRegion(\Throwable $e): ?string
    {
        if ($e instanceof AwsException && $e->getResponse()) {
            $h = $e->getResponse()->getHeaderLine('x-amz-bucket-region');
            if ($h !== '') return $h;
            if (preg_match("/expecting '([a-z0-9-]+)'/", (string) $e->getAwsErrorMessage(), $m)) return $m[1];
        }
        return null;
    }

    /** True when the exception means "never reached S3" (wrong endpoint, no internet, timeout). */
    private static function unreachable(\Throwable $e): bool
    {
        return $e instanceof AwsException && !$e->getResponse();
    }

    private static function short(\Throwable $e): string
    {
        $m = $e instanceof AwsException ? ($e->getAwsErrorMessage() ?: $e->getMessage()) : $e->getMessage();
        return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $m))), 160, '...');
    }

    /** @return array list of check results */
    public function run(array $c, string $origin): array
    {
        $out = [];
        $missing = array_filter(['bucket' => 'bucket name', 'region' => 'region', 'key' => 'access key id', 'secret' => 'secret access key'], fn ($label, $k) => trim((string) ($c[$k] ?? '')) === '', ARRAY_FILTER_USE_BOTH);
        if ($missing) {
            return [$this->row('settings', 'Settings are complete', 'fail', 'Missing: ' . implode(', ', $missing) . '.', 'Fill in the missing fields (or save them first), then test again.')];
        }
        $bucket = $c['bucket'];
        try {
            $s3 = $this->makeClient($c);
        } catch (\Throwable $e) {
            return [$this->row('settings', 'Settings are valid', 'fail', 'The settings could not be used: ' . self::short($e), 'Check the region and the endpoint.')];
        }

        $accepted = null;   // credentials accepted by AWS: true / false / null (not known)
        $actualRegion = null;

        // (a) credentials  +  (b) bucket and region -------------------------------------------------
        $a = null;
        $b = null;
        try {
            $r = $s3->getBucketLocation(['Bucket' => $bucket]);
            $loc = (string) ($r['LocationConstraint'] ?? '');
            $actualRegion = $loc === '' ? 'us-east-1' : ($loc === 'EU' ? 'eu-west-1' : $loc);
            $accepted = true;
            $a = $this->row('credentials', 'AWS accepts the access key', 'ok', 'The access key and secret were accepted.');
            if ($actualRegion === $c['region']) {
                $b = $this->row('bucket', 'Bucket found, region correct', 'ok', 'The bucket exists in ' . $actualRegion . '.');
            } else {
                $b = $this->row('bucket', 'Bucket found, region correct', 'fail', 'The bucket is in the region ' . $actualRegion . ', but the region typed here is ' . $c['region'] . '.', 'Change the region to ' . $actualRegion . ' and test again.');
            }
        } catch (\Throwable $e) {
            $code = self::code($e);
            $http = self::status($e);
            if (self::unreachable($e)) {
                $a = $this->row('credentials', 'AWS accepts the access key', 'fail', 'Could not reach the storage service (' . self::short($e) . ').', 'Check the server has internet access, and that the endpoint (under Advanced) is empty for Amazon S3 or correct for your S3-compatible storage.');
                $b = $this->row('bucket', 'Bucket found, region correct', 'skip', 'Not checked: the storage service could not be reached.');
            } elseif (in_array($code, ['InvalidAccessKeyId', 'SignatureDoesNotMatch', 'InvalidToken', 'ExpiredToken', 'TokenRefreshRequired'], true)) {
                $accepted = false;
                $why = $code === 'InvalidAccessKeyId' ? 'AWS does not know this access key id.' : ($code === 'SignatureDoesNotMatch' ? 'The secret access key does not match the access key id.' : 'The access key is not valid (' . $code . ').');
                $a = $this->row('credentials', 'AWS accepts the access key', 'fail', $why, 'In AWS open IAM > Users > your user > Security credentials, create a new access key and paste both the key id and the secret here. Check there is no extra space.');
                $b = $this->row('bucket', 'Bucket found, region correct', 'skip', 'Not checked: the access key was refused.');
            } elseif ($code === 'NoSuchBucket' || $http === 404) {
                $accepted = true;
                $a = $this->row('credentials', 'AWS accepts the access key', 'ok', 'The access key and secret were accepted.');
                $b = $this->row('bucket', 'Bucket found, region correct', 'fail', 'There is no bucket called "' . $bucket . '".', 'Check the spelling of the bucket name (copy it from the S3 console) and the region.');
            } elseif (in_array($code, ['PermanentRedirect', 'AuthorizationHeaderMalformed', 'IllegalLocationConstraintException'], true) || in_array($http, [301, 307, 400], true) && self::bucketRegion($e)) {
                $accepted = null;
                $actualRegion = self::bucketRegion($e);
                $where = $actualRegion ? 'in the region ' . $actualRegion : 'in another region';
                $a = $this->row('credentials', 'AWS accepts the access key', 'warn', 'Could not be confirmed yet because the region is wrong.');
                $b = $this->row('bucket', 'Bucket found, region correct', 'fail', 'The bucket lives ' . $where . ', not in ' . $c['region'] . '.', $actualRegion ? 'Change the region to ' . $actualRegion . ' and test again.' : 'Pick the region shown for the bucket in the S3 console and test again.');
            } elseif ($code === 'AccessDenied' || $http === 403) {
                // signed correctly, but this user may not ask for the location: fall back to HeadBucket
                $accepted = true;
                $a = $this->row('credentials', 'AWS accepts the access key', 'ok', 'The access key and secret were accepted.');
                $b = $this->headBucket($s3, $bucket, $c['region']);
                if ($b['status'] === 'ok') {
                    $b['message'] .= ' (The user is not allowed to read the bucket location; add s3:GetBucketLocation to the IAM policy.)';
                }
            } else {
                $a = $this->row('credentials', 'AWS accepts the access key', 'fail', 'AWS answered with an error: ' . ($code ?: 'HTTP ' . $http) . ' - ' . self::short($e), 'Read the message above; if it is unclear, copy it to the developer.');
                $b = $this->row('bucket', 'Bucket found, region correct', 'skip', 'Not checked.');
            }
        }
        $out[] = $a;
        $out[] = $b;

        // (c) write, (d) read, (e) delete ---------------------------------------------------------
        $key = ScanFileStorage::rootFolder() . '/_connection-test/' . Str::lower(Str::random(16)) . '.txt';
        $blocked = $a['status'] === 'fail' || $b['status'] === 'fail';
        if ($blocked) {
            $out[] = $this->row('write', 'Can save a file', 'skip', 'Not checked: fix the problem above first.');
            $out[] = $this->row('read', 'Can open a file with a secure link', 'skip', 'Not checked: fix the problem above first.');
            $out[] = $this->row('delete', 'Can delete a file', 'skip', 'Not checked: fix the problem above first.');
        } else {
            $wrote = false;
            try {
                $s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => 'ok', 'ContentType' => 'text/plain']);
                $wrote = true;
                $out[] = $this->row('write', 'Can save a file', 'ok', 'A small test file was saved in "' . dirname(dirname($key)) . '/_connection-test".');
            } catch (\Throwable $e) {
                $denied = in_array(self::code($e), ['AccessDenied', 'AllAccessDisabled'], true) || self::status($e) === 403;
                $out[] = $this->row('write', 'Can save a file', 'fail',
                    $denied ? 'The access key is not allowed to write to this bucket.' : 'Saving a test file failed: ' . (self::code($e) ?: self::short($e)) . '.',
                    $denied ? 'Add s3:PutObject (and the other file permissions of the IAM policy shown below) for "arn:aws:s3:::' . $bucket . '/*" to the IAM user, then test again.' : 'Check the endpoint and the bucket settings, then test again.');
            }

            if ($wrote) {
                try {
                    $url = (string) $s3->createPresignedRequest($s3->getCommand('GetObject', ['Bucket' => $bucket, 'Key' => $key]), '+5 minutes')->getUri();
                    $resp = Http::connectTimeout(5)->timeout(15)->get($url);
                    if ($resp->successful() && $resp->body() === 'ok') {
                        $out[] = $this->row('read', 'Can open a file with a secure link', 'ok', 'The test file was read back through a short-lived signed link, the way the app opens scan files.');
                    } else {
                        $denied = $resp->status() === 403;
                        $out[] = $this->row('read', 'Can open a file with a secure link', 'fail',
                            $denied ? 'The signed link was refused (HTTP 403).' : 'The signed link did not return the file (HTTP ' . $resp->status() . ').',
                            $denied ? 'Add s3:GetObject for "arn:aws:s3:::' . $bucket . '/*" to the IAM policy. Also check the server clock is correct.' : 'Check the endpoint and region, then test again.');
                    }
                } catch (\Throwable $e) {
                    $out[] = $this->row('read', 'Can open a file with a secure link', 'fail', 'Could not fetch the signed link: ' . self::short($e), 'Check the server has internet access and the endpoint is right.');
                }
            } else {
                $out[] = $this->row('read', 'Can open a file with a secure link', 'skip', 'Not checked: the test file could not be saved.');
            }

            // always try to clean up, even when a step above failed
            try {
                $s3->deleteObject(['Bucket' => $bucket, 'Key' => $key]);
                $out[] = $wrote
                    ? $this->row('delete', 'Can delete a file', 'ok', 'The test file was deleted again; nothing is left behind.')
                    : $this->row('delete', 'Can delete a file', 'skip', 'No test file was saved, so there was nothing to delete.');
            } catch (\Throwable $e) {
                $denied = in_array(self::code($e), ['AccessDenied'], true) || self::status($e) === 403;
                $out[] = $wrote
                    ? $this->row('delete', 'Can delete a file', 'fail', $denied ? 'The access key is not allowed to delete files.' : 'Deleting the test file failed: ' . (self::code($e) ?: self::short($e)) . '.',
                        'Add s3:DeleteObject for "arn:aws:s3:::' . $bucket . '/*" to the IAM policy. The test file "' . $key . '" can be removed by hand.')
                    : $this->row('delete', 'Can delete a file', 'skip', 'No test file was saved, so there was nothing to delete.');
            }
        }

        // (f) CORS ---------------------------------------------------------------------------------
        $out[] = $blocked
            ? $this->row('cors', 'Browser access (CORS)', 'skip', 'Not checked: fix the problem above first.')
            : $this->cors($s3, $bucket, $origin);

        // (g) Block Public Access ------------------------------------------------------------------
        $out[] = $this->row('public', 'Block Public Access', 'info', 'Keep "Block all public access" ON. The app never makes files public; it opens them with short-lived signed links.');
        return $out;
    }

    private function headBucket(S3Client $s3, string $bucket, string $region): array
    {
        $label = 'Bucket found, region correct';
        try {
            $s3->headBucket(['Bucket' => $bucket]);
            return $this->row('bucket', $label, 'ok', 'The bucket exists and can be listed.');
        } catch (\Throwable $e) {
            $http = self::status($e);
            if ($http === 301 || $http === 400 && self::bucketRegion($e)) {
                $r = self::bucketRegion($e);
                return $this->row('bucket', $label, 'fail', 'The bucket lives ' . ($r ? 'in the region ' . $r : 'in another region') . ', not in ' . $region . '.', $r ? 'Change the region to ' . $r . ' and test again.' : 'Pick the bucket\'s region from the S3 console.');
            }
            if ($http === 404) return $this->row('bucket', $label, 'fail', 'There is no bucket called "' . $bucket . '".', 'Check the spelling of the bucket name and the region.');
            if ($http === 403) return $this->row('bucket', $label, 'warn', 'The access key is not allowed to look at the bucket itself (or the bucket belongs to another AWS account).', 'Add s3:ListBucket and s3:GetBucketLocation on "arn:aws:s3:::' . $bucket . '" to the IAM policy. The file checks below show whether the bucket works anyway.');
            return $this->row('bucket', $label, 'fail', 'The bucket check failed: ' . (self::code($e) ?: self::short($e)), 'Check the bucket name, region and endpoint.');
        }
    }

    /** Does the bucket's CORS let this site's browsers read files with Range requests? */
    public function cors(S3Client $s3, string $bucket, string $origin): array
    {
        $label = 'Browser access (CORS)';
        $rule = 'Open the bucket > Permissions > Cross-origin resource sharing (CORS) > Edit, and paste the CORS rule shown below (it already contains this site: ' . $origin . ').';
        try {
            $rules = $s3->getBucketCors(['Bucket' => $bucket])['CORSRules'] ?? [];
        } catch (\Throwable $e) {
            $code = self::code($e);
            if ($code === 'NoSuchCORSConfiguration' || self::status($e) === 404) {
                return $this->row('cors', $label, 'fail', 'The bucket has no CORS rule, so browsers cannot upload to it or open large files.', $rule);
            }
            if ($code === 'AccessDenied' || self::status($e) === 403) {
                return $this->row('cors', $label, 'warn', 'Could not check: this access key may not read the bucket CORS settings.', 'Either add s3:GetBucketCors on the bucket to the IAM policy (optional), or just make sure the CORS rule shown below is set on the bucket.');
            }
            return $this->row('cors', $label, 'warn', 'Could not check the CORS settings: ' . (($code ?: self::short($e))) . '.', $rule);
        }
        $lower = fn ($a) => array_map('strtolower', (array) $a);
        $problems = [];
        $any = false;
        foreach ($rules as $r) {
            $origins = (array) ($r['AllowedOrigins'] ?? []);
            $originOk = false;
            foreach ($origins as $o) {
                if ($o === '*' || strcasecmp(rtrim($o, '/'), rtrim($origin, '/')) === 0) { $originOk = true; break; }
                if (strpos($o, '*') !== false && preg_match('/^' . str_replace('\*', '.*', preg_quote($o, '/')) . '$/i', $origin)) { $originOk = true; break; }
            }
            if (!$originOk) continue;
            $any = true;
            $methods = array_map('strtoupper', (array) ($r['AllowedMethods'] ?? []));
            $headers = $lower($r['AllowedHeaders'] ?? []);
            $expose = $lower($r['ExposeHeaders'] ?? []);
            $p = [];
            // the browser uploads straight to the bucket with a signed PUT, and reads with GET (Range) / HEAD
            if (array_diff(['GET', 'HEAD', 'PUT'], $methods)) $p[] = 'GET, HEAD and PUT must all be allowed methods (AllowedMethods)';
            if (!in_array('*', $headers, true) && !in_array('range', $headers, true)) $p[] = 'the Range header must be allowed (AllowedHeaders)';
            if (!in_array('content-range', $expose, true)) $p[] = 'Content-Range must be exposed (ExposeHeaders)';
            if (!$p) return $this->row('cors', $label, 'ok', 'The bucket CORS rule allows this site (' . $origin . ') to read files, including partial (Range) reads.');
            $problems = $p;
        }
        if (!$any) return $this->row('cors', $label, 'fail', 'The bucket has CORS rules, but none allows this site (' . $origin . ').', $rule);
        return $this->row('cors', $label, 'fail', 'The CORS rule for this site is incomplete: ' . implode('; ', $problems) . '.', $rule);
    }
}
