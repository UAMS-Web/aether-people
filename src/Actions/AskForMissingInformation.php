<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Actions;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Collection;
use Statamic\Actions\Action;
use Statamic\Entries\Entry;
use Statamic\Facades\User;
use UAMSWeb\Aether\People\InformationRequests\InformationRequestRefused;
use UAMSWeb\Aether\People\InformationRequests\InformationRequests;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * CP action that emails one person a link to the form for the information missing from their entry
 * (UAMS-Web/aether-people#486).
 *
 * It is offered for one person at a time, to a user who may edit that person, and only once the host
 * has set the form's address.
 */
class AskForMissingInformation extends Action
{
    /**
     * Icon shown next to the action in the CP.
     *
     * @var string
     */
    public $icon = 'mail';

    /**
     * The action's display title.
     */
    #[\Override]
    public static function title(): string
    {
        return 'Ask for missing information';
    }

    /**
     * Only show on a person, once there is a form to send them to.
     *
     * @param  mixed  $item
     */
    #[\Override]
    public function visibleTo($item): bool
    {
        return $item instanceof Entry
            && $item->collectionHandle() === PeopleCollection::handle()
            && InformationRequests::formUrl() !== null;
    }

    /**
     * Never show for several people at once: each one may be refused for a reason of their own.
     *
     * @param  Collection<int, mixed>  $items
     */
    #[\Override]
    public function visibleToBulk($items): bool
    {
        return false;
    }

    /**
     * Allow a user who may edit the person. The people editing scope is part of that answer.
     *
     * @param  Authorizable|null  $user
     * @param  mixed  $item
     */
    #[\Override]
    public function authorize($user, $item): bool
    {
        return $this->visibleTo($item) && $user instanceof Authorizable && $user->can('edit', $item);
    }

    /**
     * The question asked before the email goes out.
     */
    #[\Override]
    public function confirmationText(): string
    {
        return 'This emails the person at their UAMS address, with a link to the form for the information their profile is missing.';
    }

    /**
     * The confirming button.
     */
    #[\Override]
    public function buttonText(): string
    {
        return 'Send the request';
    }

    /**
     * Send the request, and say that it went.
     *
     * Statamic shows the editor the message of an exception thrown here, so a refusal explains itself.
     *
     * @param  Collection<int, mixed>  $items
     * @param  array<string, mixed>  $values
     *
     * @throws InformationRequestRefused When the person cannot be asked, with the reason
     */
    #[\Override]
    public function run($items, $values): string
    {
        $person = $items->first();

        if ($items->count() !== 1 || ! $person instanceof Entry) {
            throw new InformationRequestRefused('Ask one person at a time.');
        }

        $by = User::current()?->getAuthIdentifier();

        app(InformationRequests::class)->send($person, \is_scalar($by) ? (string) $by : '');

        return 'The request was sent.';
    }
}
