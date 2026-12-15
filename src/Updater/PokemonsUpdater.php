<?php

declare(strict_types=1);

namespace App\Updater;

use App\Helper\ColorSetsParser;
use Symfony\Component\Uid\Uuid;

/**
 * @psalm-suppress PropertyNotSetInConstructor
 */
class PokemonsUpdater extends AbstractUpdater
{
    #[\Override]
    protected string $sheetName = 'Pokémons';
    #[\Override]
    protected string $tableName = 'pokemon';
    #[\Override]
    protected string $statisticName = 'pokemons';
    #[\Override]
    protected string $headerCellsRange = 'A1:AT1';

    /** @var array<int, string> */
    #[\Override]
    protected array $recordsCellsRanges = ['A2:AT'];

    #[\Override]
    protected function getExpectedHeader(): array
    {
        return [
            'Bankable',
            'Breeedable Form',
            'Bankable-ish',
            '#Origin',
            '#Games First Appears On',
            '#Form variant',
            '#Regional form',
            '#Special form',
            '#Category form',
            '#Family',
            'Family order',
            'Slug',
            'Nom Complet',
            'Nom simplifié',
            'Forme',
            'Nom Complet Fr',
            'Nom simplifié Fr',
            'Forme Fr',
            'Dex',
            'Small Regular',
            'Small Shiny',
            'Big Regular',
            'Big Shiny',
            'Icon',
            'Small Regular Url',
            'Small Shiny Url',
            'Big Regular Url',
            'Big Shiny Url',
            '#Type 1',
            '#Type 2',
            'Species number',
            'MBCMechachu sprites index',
            'PokemonDB icon name',
            'PokemonDB icon dex',
            'generic-slug',
            '#Groups',
            'Small Regular Credit',
            'Small Shiny Credit',
            'Big Regular Credit',
            'Big Shiny Credit',
            'Regular colours codes',
            'Shiny coulours codes',
            'Regular colours names',
            'Shiny coulours names',
            'Noms Couleurs normal',
            'Noms Couleurs chromatique',
        ];
    }

    #[\Override]
    protected function upsertRecord(array $record): void
    {
        // Rows below the Pokémons list can still have values in the colour columns
        if ('' === $record['Slug']) {
            return;
        }

        $newRecord = $this->transformRecord($record);

        $sqlParameters = $this->getSqlParametersFromPokemon($newRecord) + [
            'names' => $this->namesParameter($record, 'Nom Complet', 'Nom Complet Fr'),
            'simplifiedNames' => $this->namesParameter($record, 'Nom simplifié', 'Nom simplifié Fr'),
            'formsLabels' => $this->namesParameter($record, 'Forme', 'Forme Fr'),
        ];

        $this->executeQuery($this->getUpsertSql(), $sqlParameters);

        $slug = (string) $newRecord['slug'];
        $this->upsertImageCredit($slug, 'small', false, (string) $newRecord['smallRegularCredit']);
        $this->upsertImageCredit($slug, 'small', true, (string) $newRecord['smallShinyCredit']);
        $this->upsertImageCredit($slug, 'big', false, (string) $newRecord['bigRegularCredit']);
        $this->upsertImageCredit($slug, 'big', true, (string) $newRecord['bigShinyCredit']);

        $this->upsertAllColorSets($slug, $newRecord);

        $this->statistic->increment();
    }

    /**
     * @param string[] $record
     *
     * @return bool[]|int[]|string[]
     */
    protected function transformRecord(array $record): array
    {
        $isBankable = filter_var($record['Bankable'], FILTER_VALIDATE_BOOLEAN);

        $isBankableish = filter_var($record['Bankable-ish'], FILTER_VALIDATE_BOOLEAN);

        return [
            'name' => $record['Nom Complet'],
            'simplifiedName' => $record['Nom simplifié'],
            'formsLabel' => $record['Forme'],
            'frenchName' => $record['Nom Complet Fr'],
            'simplifiedFrenchName' => $record['Nom simplifié Fr'],
            'formsFrenchLabel' => $record['Forme Fr'],
            'nationalDexNumber' => (int) $record['Dex'],
            'family' => $record['#Family'],
            'familyOrder' => $record['Family order'],
            'bankable' => $isBankable,
            'bankableish' => $isBankableish,
            'originalGameBundle' => $record['#Games First Appears On'],
            'originGeneration' => $record['#Origin'],
            'variantForm' => $record['#Form variant'],
            'regionalForm' => $record['#Regional form'],
            'specialForm' => $record['#Special form'],
            'categoryForm' => $record['#Category form'],
            'primaryType' => $record['#Type 1'],
            'secondaryType' => $record['#Type 2'],
            'iconName' => $record['Icon'],
            'slug' => $record['Slug'],
            'smallRegularCredit' => $record['Small Regular Credit'],
            'smallShinyCredit' => $record['Small Shiny Credit'],
            'bigRegularCredit' => $record['Big Regular Credit'],
            'bigShinyCredit' => $record['Big Shiny Credit'],
            'regularColorsCodes' => $record['Regular colours codes'],
            'shinyColorsCodes' => $record['Shiny coulours codes'],
            'regularColorsNames' => $record['Regular colours names'],
            'shinyColorsNames' => $record['Shiny coulours names'],
            'regularColorsFrenchNames' => $record['Noms Couleurs normal'],
            'shinyColorsFrenchNames' => $record['Noms Couleurs chromatique'],
        ];
    }

    private function upsertImageCredit(string $pokemonSlug, string $size, bool $isShiny, string $source): void
    {
        if ('' === $source) {
            $this->deleteImageCredit($pokemonSlug, $size, $isShiny);

            return;
        }

        $sql = <<<'SQL'
            INSERT INTO pokemon_image_credit (id, pokemon_id, size, is_shiny, source)
            VALUES (
                :id,
                (SELECT id FROM pokemon WHERE slug = :slug),
                :size,
                :isShiny,
                :source
            )
            ON CONFLICT (pokemon_id, size, is_shiny)
            DO
            UPDATE
            SET source = excluded.source
            SQL;

        $this->executeQuery($sql, [
            'id' => (string) Uuid::v4(),
            'slug' => $pokemonSlug,
            'size' => $size,
            'isShiny' => (int) $isShiny,
            'source' => $source,
        ]);
    }

    private function deleteImageCredit(string $pokemonSlug, string $size, bool $isShiny): void
    {
        $sql = <<<'SQL'
            DELETE FROM pokemon_image_credit
            WHERE pokemon_id = (SELECT id FROM pokemon WHERE slug = :slug)
                AND size = :size
                AND is_shiny = :isShiny
            SQL;

        $this->executeQuery($sql, [
            'slug' => $pokemonSlug,
            'size' => $size,
            'isShiny' => (int) $isShiny,
        ]);
    }

    /**
     * @param bool[]|int[]|string[] $record
     */
    private function upsertAllColorSets(string $pokemonSlug, array $record): void
    {
        $this->upsertColorSets(
            $pokemonSlug,
            false,
            (string) $record['regularColorsCodes'],
            (string) $record['regularColorsNames'],
            (string) $record['regularColorsFrenchNames'],
        );
        $this->upsertColorSets(
            $pokemonSlug,
            true,
            (string) $record['shinyColorsCodes'],
            (string) $record['shinyColorsNames'],
            (string) $record['shinyColorsFrenchNames'],
        );
    }

    private function upsertColorSets(
        string $pokemonSlug,
        bool $isShiny,
        string $codes,
        string $names,
        string $frenchNames,
    ): void {
        $this->executeQuery(
            <<<'SQL'
                DELETE FROM pokemon_color_set
                WHERE pokemon_id = (SELECT id FROM pokemon WHERE slug = :slug)
                    AND is_shiny = :isShiny
                SQL,
            [
                'slug' => $pokemonSlug,
                'isShiny' => (int) $isShiny,
            ]
        );

        try {
            $sets = ColorSetsParser::parse($codes, $names, $frenchNames);
        } catch (\InvalidArgumentException $e) {
            $this->logger->warning(
                'Invalid colour sets, they are ignored',
                [
                    'slug' => $pokemonSlug,
                    'isShiny' => $isShiny,
                    'reason' => $e->getMessage(),
                ]
            );

            return;
        }

        foreach ($sets as $index => $set) {
            $this->executeQuery(
                <<<'SQL'
                    INSERT INTO pokemon_color_set (id, pokemon_id, is_shiny, position, codes, names, french_names, localized_names)
                    VALUES (
                        :id,
                        (SELECT id FROM pokemon WHERE slug = :slug),
                        :isShiny,
                        :position,
                        :codes,
                        :names,
                        :frenchNames,
                        CAST(:localizedNames AS jsonb)
                    )
                    SQL,
                [
                    'id' => (string) Uuid::v4(),
                    'slug' => $pokemonSlug,
                    'isShiny' => (int) $isShiny,
                    'position' => $index + 1,
                    'codes' => $set['codes'],
                    'names' => $set['names'],
                    'frenchNames' => $set['french_names'],
                    'localizedNames' => json_encode(['en' => $set['names'], 'fr' => $set['french_names']], \JSON_THROW_ON_ERROR),
                ]
            );
        }
    }

    private function getUpsertSql(): string
    {
        return <<<'SQL'
                    INSERT INTO pokemon (
                        id,
                        name,
                        simplified_name,
                        forms_label,
                        french_name,
                        simplified_french_name,
                        forms_french_label,
                        names,
                        simplified_names,
                        forms_labels,
                        national_dex_number,
                        family,
                        family_order,
                        bankable,
                        bankableish,
                        original_game_bundle_id,
                        origin_generation_id,
                        variant_form_id,
                        regional_form_id,
                        special_form_id,
                        category_form_id,
                        primary_type_id,
                        secondary_type_id,
                        icon_name,
                        slug
                    )
                    VALUES (
                        :id,
                        :name,
                        :simplifiedName,
                        :formsLabel,
                        :frenchName,
                        :simplifiedFrenchName,
                        :formsFrenchLabel,
                        CAST(:names AS jsonb),
                        CAST(:simplifiedNames AS jsonb),
                        CAST(:formsLabels AS jsonb),
                        :nationalDexNumber,
                        :family,
                        :familyOrder,
                        :bankable,
                        :bankableish,
                        (SELECT id FROM game_bundle WHERE slug = :originalGameBundle),
                        (SELECT id FROM game_generation WHERE slug = :originGeneration),
                        (SELECT id FROM variant_form WHERE slug = :variantForm),
                        (SELECT id FROM regional_form WHERE slug = :regionalForm),
                        (SELECT id FROM special_form WHERE slug = :specialForm),
                        (SELECT id FROM category_form WHERE slug = :categoryForm),
                        (SELECT id FROM "type" WHERE slug = :primaryType),
                        (SELECT id FROM "type" WHERE slug = :secondaryType),
                        :iconName,
                        :slug
                    )
                    ON CONFLICT (slug)
                    DO
                    UPDATE
                    SET name = excluded.name,
                        simplified_name = excluded.simplified_name,
                        forms_label = excluded.forms_label,
                        french_name = excluded.french_name,
                        simplified_french_name = excluded.simplified_french_name,
                        forms_french_label = excluded.forms_french_label,
                        names = excluded.names,
                        simplified_names = excluded.simplified_names,
                        forms_labels = excluded.forms_labels,
                        national_dex_number = excluded.national_dex_number,
                        family = excluded.family,
                        family_order = excluded.family_order,
                        bankable = excluded.bankable,
                        bankableish = excluded.bankableish,
                        original_game_bundle_id = excluded.original_game_bundle_id,
                        origin_generation_id = excluded.origin_generation_id,
                        variant_form_id = excluded.variant_form_id,
                        regional_form_id = excluded.regional_form_id,
                        special_form_id = excluded.special_form_id,
                        category_form_id = excluded.category_form_id,
                        primary_type_id = excluded.primary_type_id,
                        secondary_type_id = excluded.secondary_type_id,
                        icon_name = excluded.icon_name,
                        deleted_at = NULL
            SQL;
    }

    /**
     * @param bool[]|int[]|string[] $pokemon
     *
     * @return array<string, int|string>
     */
    private function getSqlParametersFromPokemon(array $pokemon): array
    {
        return [
            'id' => (string) Uuid::v4(),
            'name' => (string) $pokemon['name'],
            'simplifiedName' => (string) $pokemon['simplifiedName'],
            'formsLabel' => (string) $pokemon['formsLabel'],
            'frenchName' => (string) $pokemon['frenchName'],
            'simplifiedFrenchName' => (string) $pokemon['simplifiedFrenchName'],
            'formsFrenchLabel' => (string) $pokemon['formsFrenchLabel'],
            'nationalDexNumber' => (int) $pokemon['nationalDexNumber'],
            'family' => (string) $pokemon['family'],
            'familyOrder' => (string) $pokemon['familyOrder'],
            'bankable' => (int) $pokemon['bankable'],
            'bankableish' => (int) $pokemon['bankableish'],
            'originalGameBundle' => (string) $pokemon['originalGameBundle'],
            'originGeneration' => (string) $pokemon['originGeneration'],
            'variantForm' => (string) $pokemon['variantForm'],
            'regionalForm' => (string) $pokemon['regionalForm'],
            'specialForm' => (string) $pokemon['specialForm'],
            'categoryForm' => (string) $pokemon['categoryForm'],
            'primaryType' => (string) $pokemon['primaryType'],
            'secondaryType' => (string) $pokemon['secondaryType'],
            'iconName' => (string) $pokemon['iconName'],
            'slug' => (string) $pokemon['slug'],
        ];
    }
}
