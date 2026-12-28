<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\InformationRequests;

use Illuminate\Support\Facades\File;

/**
 * The requests sent to people, kept apart from their entries (UAMS-Web/aether-people#486).
 *
 * Each request is a file of its own under its person's directory, so recording a request or a
 * reminder changes neither the entry nor its revisions.
 */
class InformationRequestStore
{
    /** The directory under `storage/` the store uses when none is given. */
    private const string DEFAULT_PATH = 'statamic/aether-people/information-requests';

    /**
     * @param  ?string  $directory  Where the per-person directories live, or null for the default under `storage/`.
     */
    public function __construct(private readonly ?string $directory = null) {}

    /**
     * Save a request, replacing its earlier state.
     */
    public function put(InformationRequest $request): void
    {
        $path = $this->path($request->entryId, $request->id);

        File::ensureDirectoryExists(\dirname($path));
        // Written whole or not at all, so a read at the same moment never sees half a file
        File::replace($path, json_encode($request, JSON_THROW_ON_ERROR));
    }

    /**
     * The requests sent to a person, oldest first.
     *
     * A damaged file stops the read. Leaving it out would hide a request that is still waiting.
     *
     * @param  string  $entryId  The person's entry.
     * @return list<InformationRequest>
     *
     * @throws \JsonException When a file is not valid JSON
     * @throws \ValueError When a file names a kind or state that does not exist
     */
    public function forEntry(string $entryId): array
    {
        // `glob` sorts by name, and a request's id sorts by when it was sent
        /** @var list<string> $paths */
        $paths = File::glob($this->entryDirectory($entryId).'/*.json');

        return array_map(self::read(...), $paths);
    }

    /**
     * Give one person's requests to another entry, as when a merge retires a duplicate.
     *
     * @param  string  $fromEntryId  The entry that goes away.
     * @param  string  $toEntryId  The entry that stays.
     */
    public function move(string $fromEntryId, string $toEntryId): void
    {
        try {
            $requests = $this->forEntry($fromEntryId);
        } catch (\JsonException|\ValueError $exception) {
            // The merge is already done, so leave the files for an administrator rather than fail it
            report($exception);

            return;
        }

        foreach ($requests as $request) {
            $this->put(new InformationRequest(
                $request->id,
                $toEntryId,
                $request->by,
                $request->at,
                $request->kind,
                $request->state,
                $request->reminders,
            ));
        }

        $this->forgetEntry($fromEntryId);
    }

    /**
     * Drop one request.
     */
    public function forget(InformationRequest $request): void
    {
        File::delete($this->path($request->entryId, $request->id));
    }

    /**
     * Drop every request sent to a person, as when their entry is deleted.
     *
     * @param  string  $entryId  The entry whose requests go.
     */
    public function forgetEntry(string $entryId): void
    {
        File::deleteDirectory($this->entryDirectory($entryId));
    }

    /**
     * Read one request's file.
     *
     * @throws \JsonException When the file is not valid JSON
     * @throws \ValueError When it names a kind or state that does not exist
     */
    private static function read(string $path): InformationRequest
    {
        /** @var array{id: string, entryId: string, by: string, at: string, kind: string, state: string, reminders: list<string>} $stored */
        $stored = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);

        return new InformationRequest(...[
            ...$stored,
            'kind' => InformationRequestKind::from($stored['kind']),
            'state' => InformationRequestState::from($stored['state']),
        ]);
    }

    /**
     * The file holding one request.
     */
    private function path(string $entryId, string $requestId): string
    {
        return \sprintf('%s/%s.json', $this->entryDirectory($entryId), self::token($requestId));
    }

    /**
     * The directory holding a person's requests.
     */
    private function entryDirectory(string $entryId): string
    {
        return \sprintf('%s/%s', $this->directory ?? storage_path(self::DEFAULT_PATH), self::token($entryId));
    }

    /**
     * An id that may name a file or directory. Anything but a plain token could name one elsewhere.
     */
    private static function token(string $id): string
    {
        if (preg_match('/\A[A-Za-z0-9_-]+\z/', $id) !== 1) {
            throw new \InvalidArgumentException("An id must be a plain token to name a request file, got \"{$id}\".");
        }

        return $id;
    }
}
