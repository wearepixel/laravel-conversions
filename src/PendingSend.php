<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

final readonly class PendingSend
{
    /**
     * @param  ?list<string>  $only
     * @param  list<string>  $except
     */
    public function __construct(
        private ConversionsManager $manager,
        private ?array $only = null,
        private array $except = [],
        private bool $attributedOnly = false,
    ) {}

    public function only(string ...$platforms): self
    {
        return new self($this->manager, array_values($platforms), $this->except, $this->attributedOnly);
    }

    public function except(string ...$platforms): self
    {
        return new self($this->manager, $this->only, [...$this->except, ...array_values($platforms)], $this->attributedOnly);
    }

    /**
     * Keep only the platforms whose ad the visitor clicked, going by the conversion's click IDs.
     */
    public function attributed(): self
    {
        return new self($this->manager, $this->only, $this->except, true);
    }

    public function plan(Conversion $conversion): Plan
    {
        return $this->manager->planFor($conversion, $this->only, $this->except, $this->attributedOnly);
    }

    public function send(Conversion $conversion): Plan
    {
        return $this->manager->dispatch($this->plan($conversion));
    }
}
