<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Unit;

use GouveaTech\Admin\ResourceActionDefinition;
use GouveaTech\Authorization\Permission\PermissionName;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResourceActionDefinitionTest extends TestCase
{
    public function testOmittedConfirmationKeepsLegacyStringPropertyAndSignalsTheGridDefault(): void
    {
        $action = $this->action();

        self::assertSame('Confirm this action', $action->confirmationLabel);
        self::assertTrue($action->usesDefaultConfirmationLabel());
        self::assertNull($action->confirmationLabelOverride());
    }

    public function testExplicitLegacyEnglishTextRemainsCustomInsteadOfBeingGuessedAsTheDefault(): void
    {
        $action = $this->action('Confirm this action');

        self::assertSame('Confirm this action', $action->confirmationLabel);
        self::assertFalse($action->usesDefaultConfirmationLabel());
        self::assertSame('Confirm this action', $action->confirmationLabelOverride());
    }

    public function testCustomBrazilianPortugueseConfirmationIsPreservedExactly(): void
    {
        $action = $this->action('Confirme a operação para o laboratório');

        self::assertSame('Confirme a operação para o laboratório', $action->confirmationLabel);
        self::assertSame('Confirme a operação para o laboratório', $action->confirmationLabelOverride());
    }

    public function testNullDefaultWorksForIndividualAndBulkActionsWithoutChangingTheirFlags(): void
    {
        $individual = $this->action(null, bulk: false, destructive: true);
        $bulk = $this->action(null, bulk: true, destructive: true);

        self::assertFalse($individual->bulk);
        self::assertTrue($individual->destructive);
        self::assertTrue($individual->usesDefaultConfirmationLabel());
        self::assertTrue($bulk->bulk);
        self::assertTrue($bulk->destructive);
        self::assertTrue($bulk->usesDefaultConfirmationLabel());
    }

    #[DataProvider('invalidConfirmationLabels')]
    public function testBlankOrOversizedExplicitConfirmationIsRejected(string $confirmation): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->action($confirmation);
    }

    /** @return array<string, array{string}> */
    public static function invalidConfirmationLabels(): array
    {
        return ['empty' => [''], 'whitespace' => [" \t\n"], 'oversized' => [str_repeat('x', 161)]];
    }

    private function action(?string $confirmationLabel = null, bool $bulk = false, bool $destructive = false): ResourceActionDefinition
    {
        return new ResourceActionDefinition(
            'archive',
            'Archive',
            new PermissionName('records.delete'),
            static fn (): bool => true,
            bulk: $bulk,
            destructive: $destructive,
            confirmationLabel: $confirmationLabel,
        );
    }
}
