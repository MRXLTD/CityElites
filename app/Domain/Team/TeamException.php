<?php

namespace App\Domain\Team;

use RuntimeException;

/** A refusal to do with a brand's team, with a code for the apps. */
class TeamException extends RuntimeException
{
    /** @param array<string, mixed> $context */
    private function __construct(public readonly string $reason, string $message, public readonly int $status = 409, public readonly array $context = [])
    {
        parent::__construct($message);
    }

    public static function invalidInvite(): self
    {
        return new self('invalid_invite', 'This invitation has been used or has expired. Ask for a new one.', 404);
    }

    public static function alreadyInTeam(): self
    {
        return new self('already_in_team', 'They are in the team already.');
    }

    public static function full(int $max): self
    {
        return new self('team_full', "A team has room for {$max} people.");
    }

    public static function mainStays(): self
    {
        return new self('main_stays', 'The owner of a brand stays in its team.');
    }

    public static function onlyMain(string $name): self
    {
        return new self('only_main', "Only {$name} can do this: they own the brand.", 403);
    }

    public static function managersOnly(): self
    {
        return new self('managers_only', 'Only a manager of your team can do this.', 403);
    }

    public static function tooManyBrands(int $max): self
    {
        return new self('too_many_brands', "One login can hold up to {$max} brands.");
    }

    public static function oneBrand(): self
    {
        return new self('one_brand', 'One login is for one brand at the moment.', 403);
    }

    public static function otherBrand(string $code, string $name): self
    {
        return new self('other_brand', "This belongs to {$name}.", 409, ['brand' => $code, 'name' => $name]);
    }

    public static function brandGone(): self
    {
        return new self('brand_gone', 'You are no longer in this team.', 409);
    }
}
