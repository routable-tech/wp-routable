<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\RoutableException;

/**
 * One page of a list endpoint, newest first.
 *
 * Iterate it (or `count()` it) for this page only; use {@see self::autoPaging()} to walk every page:
 *
 * ```php
 * $page = $routable->payments->list(['status' => PaymentStatus::Succeeded, 'limit' => 100]);
 * foreach ($page as $payment) { ... }            // this page: up to 100
 * foreach ($page->autoPaging() as $payment) { ... } // every matching payment, page after page
 * ```
 *
 * @template T of object
 *
 * @implements \IteratorAggregate<int, T>
 */
final class Collection implements \IteratorAggregate, \Countable
{
    /**
     * @internal Built by the services.
     *
     * @param list<T>                             $data     This page's items.
     * @param bool                                $hasMore  Whether there are more items after this page.
     * @param \Closure(string): Collection<T>     $nextPage Fetches the page after the given cursor (with the
     *                                                      original filters).
     * @param \Closure(T): string                 $cursorOf The item's cursor for `starting_after` (usually its ID).
     */
    public function __construct(
        public readonly array $data,
        public readonly bool $hasMore,
        private readonly \Closure $nextPage,
        private readonly \Closure $cursorOf,
    ) {}

    /**
     * @return \ArrayIterator<int, T>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->data);
    }

    public function count(): int
    {
        return \count($this->data);
    }

    /**
     * Whether this page is empty.
     */
    public function isEmpty(): bool
    {
        return $this->data === [];
    }

    /**
     * The next page, or null when this is the last one.
     *
     * @return Collection<T>|null
     *
     * @throws RoutableException
     */
    public function nextPage(): ?self
    {
        $last = $this->data === [] ? null : $this->data[\count($this->data) - 1];
        if (!$this->hasMore || $last === null) {
            return null;
        }

        return ($this->nextPage)(($this->cursorOf)($last));
    }

    /**
     * Every item of this page and the ones after it, fetching each next page (with `starting_after` set to the
     * last item's ID and the original filters) only when the previous one is used up.
     *
     * @return \Generator<int, T>
     *
     * @throws RoutableException When fetching a page fails.
     */
    public function autoPaging(): \Generator
    {
        $page = $this;
        while ($page !== null) {
            foreach ($page->data as $item) {
                yield $item;
            }
            $page = $page->nextPage();
        }
    }
}
