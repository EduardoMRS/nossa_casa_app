<?php

namespace App\Services\Media;

use App\Models\LiveRestreamTarget;
use App\Models\LiveStream;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

class MediaMtxClient
{
    public function addPath(LiveStream $liveStream): void
    {
        $this->request()
            ->post('/v3/config/paths/add/'.rawurlencode($liveStream->path), $this->pathConfiguration($liveStream))
            ->throw();
    }

    public function patchPath(LiveStream $liveStream): void
    {
        $response = $this->request()
            ->patch('/v3/config/paths/patch/'.rawurlencode($liveStream->path), $this->pathConfiguration($liveStream, includeEmptyRestream: true));

        if ($response->notFound()) {
            $this->addPath($liveStream);

            return;
        }

        $response->throw();
    }

    /** @return list<string> */
    public function configuredPathNames(): array
    {
        $response = $this->request()
            ->get('/v3/config/paths/list')
            ->throw();

        return collect($response->json('items', []))
            ->pluck('name')
            ->filter(fn (mixed $name): bool => is_string($name))
            ->values()
            ->all();
    }

    public function removePath(LiveStream $liveStream): void
    {
        $response = $this->request()
            ->delete('/v3/config/paths/delete/'.rawurlencode($liveStream->path));

        if ($response->failed() && ! $response->notFound()) {
            throw new RequestException($response);
        }
    }

    private function request(): PendingRequest
    {
        $request = Http::baseUrl(rtrim((string) config('media.mediamtx.api_url'), '/'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout((float) config('media.mediamtx.connect_timeout'))
            ->timeout((float) config('media.mediamtx.timeout'))
            ->retry(
                [100, 500],
                when: fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && $exception->response->serverError()),
                throw: false,
            );

        $apiToken = config('media.mediamtx.api_token');

        return is_string($apiToken) && $apiToken !== ''
            ? $request->withToken($apiToken)
            : $request;
    }

    /**
     * @return array<string, mixed>
     */
    private function pathConfiguration(LiveStream $liveStream, bool $includeEmptyRestream = false): array
    {
        $config = [
            'source' => $liveStream->input_mode === 'publisher' ? 'publisher' : $liveStream->source_url,
            'sourceOnDemand' => $liveStream->source_on_demand,
            'record' => $liveStream->record,
            'recordPath' => rtrim((string) config('media.recordings_root'), '/\\')
                .'/%path/%Y-%m-%d_%H-%M-%S-%f',
            'recordSegmentDuration' => config('media.mediamtx.record_segment_duration'),
            'recordDeleteAfter' => '0s',
        ];

        $restreamCommand = $this->buildRestreamCommand($liveStream);

        if ($restreamCommand !== null) {
            $config['runOnReady'] = $restreamCommand;
            $config['runOnReadyRestart'] = true;
        } elseif ($includeEmptyRestream) {
            $config['runOnReady'] = '';
            $config['runOnReadyRestart'] = false;
        }

        return $config;
    }

    private function buildRestreamCommand(LiveStream $liveStream): ?string
    {
        $maxTargets = max(1, (int) config('media.restream.max_targets_per_stream', LiveStream::MAX_RESTREAM_TARGETS));

        $targets = $liveStream->restreamTargets()
            ->where('is_active', true)
            ->limit($maxTargets)
            ->get();

        if ($targets->isEmpty()) {
            return null;
        }

        $teeOutputs = $targets
            ->map(function (LiveRestreamTarget $target): string {
                $destination = str_replace(['\\', '|', '[', ']'], ['\\\\', '\\|', '\\[', '\\]'], $target->destinationUrl());

                return '[f=flv:onfail=ignore]'.$destination;
            })
            ->implode('|');

        $ffmpeg = escapeshellarg((string) config('media.restream.ffmpeg_bin', 'ffmpeg'));
        $teeArg = escapeshellarg($teeOutputs);

        return "{$ffmpeg} -hide_banner -loglevel error -i \"rtmp://127.0.0.1:1935/\$MTX_PATH\" -c copy -f tee {$teeArg}";
    }
}
