<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Section;
use Filament\Forms\Form;

/** Keep master-data guidance available beside its section or field. */
class MasterDataForm
{
    public static function configure(Form $form): Form
    {
        foreach ($form->getFlatComponents(withHidden: true) as $index => $component) {
            // Retain the original help configuration and its live record/state context.
            $source = clone $component;

            if ($component instanceof Section && filled($component->getDescription())) {
                $component->description(null)->headerActions([
                    self::help('section_'.$index, 'Info '.$component->getHeading(), fn () => $source->getDescription()),
                ]);
            }

            if ($component instanceof Field && filled($component->getHelperText())) {
                $component->helperText(null)->hintAction(
                    self::help('field_'.$index, 'Info '.$component->getLabel(), fn () => $source->getHelperText()),
                );
            }
        }

        return $form;
    }

    protected static function help(string $name, string $label, \Closure $description): Action
    {
        return Action::make('master_help_'.$name)->label($label)
            ->view('filament.actions.info-popover', ['description' => $description]);
    }
}
