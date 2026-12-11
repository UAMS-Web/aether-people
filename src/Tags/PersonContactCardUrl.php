<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Tags;

use Statamic\Entries\Entry;
use Statamic\Tags\Parameters;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\People\Support\PersonContactCard;

/** Return a public contact card URL only when the download is available. */
final class PersonContactCardUrl extends Tags
{
    public function index(): string
    {
        /** @var Parameters $params */
        $params = $this->params;
        $id = $params->get('person');

        return is_string($id) && PersonContactCard::findDownloadable($id) instanceof Entry
            ? route('aether-people.contact-card', ['person' => $id])
            : '';
    }
}
