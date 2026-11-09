<?php

declare(strict_types=1);

namespace CompanyEnrich\Internal;

/**
 * Drives cURL one step at a time, so large downloads can be read lazily.
 *
 * @internal
 */
final class CurlTransport implements Transport
{
    private const SELECT_TIMEOUT = 0.25;

    public function send(TransportRequest $request): TransportResponse
    {
        $state = new CurlState();
        $handle = curl_init($request->url);
        if ($handle === false) {
            throw new TransportException('Could not start a cURL request');
        }
        curl_setopt_array($handle, $this->curlOptions($request, $state));

        $multi = curl_multi_init();
        curl_multi_add_handle($multi, $handle);

        // A download may legitimately outlast the timeout, so only a stalled one is stopped.
        $stallTimeout = $request->stream && $request->timeout !== null && $request->timeout > 0 ? $request->timeout : null;

        while (!$state->headersComplete && !$state->finished) {
            $this->pump($multi, $state, $stallTimeout);
        }

        if (!$state->headersComplete) {
            curl_multi_remove_handle($multi, $handle);
            curl_multi_close($multi);

            throw $state->failure ?? new TransportException('The server closed the connection without responding');
        }

        return new TransportResponse($state->status, $state->headers, $this->chunks($multi, $handle, $state, $stallTimeout));
    }

    public function pause(float $seconds): void
    {
        usleep((int) ($seconds * 1_000_000));
    }

    /**
     * Yields the body as it arrives. Destroying the generator early aborts the transfer.
     */
    private function chunks(\CurlMultiHandle $multi, \CurlHandle $handle, CurlState $state, ?float $stallTimeout): \Generator
    {
        try {
            while (true) {
                while ($state->chunks !== []) {
                    yield array_shift($state->chunks);
                    // Time the caller spends on a record is not a network stall.
                    $state->touch();
                }
                if ($state->finished) {
                    if ($state->failure !== null) {
                        throw $state->failure;
                    }

                    return;
                }
                $this->pump($multi, $state, $stallTimeout);
            }
        } finally {
            curl_multi_remove_handle($multi, $handle);
            curl_multi_close($multi);
        }
    }

    private function pump(\CurlMultiHandle $multi, CurlState $state, ?float $stallTimeout): void
    {
        do {
            $status = curl_multi_exec($multi, $running);
        } while ($status === CURLM_CALL_MULTI_PERFORM);

        if ($status !== CURLM_OK) {
            $state->failure = new TransportException((string) curl_multi_strerror($status));
            $state->finished = true;

            return;
        }

        while (($info = curl_multi_info_read($multi)) !== false) {
            $result = $info['result'];
            if ($result !== CURLE_OK) {
                $message = curl_error($info['handle']);
                $state->failure = new TransportException(
                    $message !== '' ? $message : (string) curl_strerror($result),
                    $result === CURLE_OPERATION_TIMEDOUT,
                );
            }
            $state->finished = true;
        }

        if ($running === 0) {
            $state->finished = true;

            return;
        }

        if ($state->chunks !== []) {
            return;
        }

        if ($stallTimeout !== null && hrtime(true) / 1e9 - $state->lastActivity > $stallTimeout) {
            $state->failure = new TransportException("No data received for {$stallTimeout} seconds", true);
            $state->finished = true;

            return;
        }

        if (curl_multi_select($multi, self::SELECT_TIMEOUT) === -1) {
            usleep(1000);
        }
    }

    private function curlOptions(TransportRequest $request, CurlState $state): array
    {
        $headers = ['Expect:'];
        foreach ($request->headers as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        $options = [
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',
            // Lets timeouts below one second work.
            CURLOPT_NOSIGNAL => true,
            CURLOPT_HEADERFUNCTION => $state->onHeader(...),
            CURLOPT_WRITEFUNCTION => $state->onBody(...),
        ];

        if ($request->method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $request->body ?? '';
        }

        if ($request->timeout !== null && $request->timeout > 0) {
            $options[CURLOPT_CONNECTTIMEOUT_MS] = (int) ceil($request->timeout * 1000);
            if (!$request->stream) {
                $options[CURLOPT_TIMEOUT_MS] = (int) ceil($request->timeout * 1000);
            }
        }

        return $options;
    }
}
