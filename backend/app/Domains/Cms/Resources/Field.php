<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Cms\Images;

/** One field of a CMS form: how it looks and what it accepts. */
final readonly class Field
{
    /**
     * @param  'text'|'textarea'|'html'|'image'|'number'|'select'|'slug'|'checkbox'|'password'|'links'  $type
     * @param  list<mixed>  $rules
     * @param  array<int|string, string>  $options  Choices of a select, by value
     * @param  bool  $saved  False when it is only checked and no column of the item
     */
    private function __construct(
        public string $name,
        public string $label,
        public string $type,
        public array $rules,
        public string $section = '',
        public ?string $hint = null,
        public bool $required = false,
        public array $options = [],
        public bool $saved = true,
    ) {}

    public static function text(string $name, string $label, bool $required = false, string $section = '', ?string $hint = null): self
    {
        return new self($name, $label, 'text', ['string', 'max:255'], $section, $hint, $required);
    }

    public static function textarea(string $name, string $label, bool $required = false, string $section = '', ?string $hint = null): self
    {
        return new self($name, $label, 'textarea', ['string', 'max:20000'], $section, $hint, $required);
    }

    /** A list of links, as text with one per line: "text | address". */
    public static function links(string $name, string $label, string $section = '', ?string $hint = null): self
    {
        return new self($name, $label, 'links', ['string', 'max:5000'], $section, $hint, true);
    }

    public static function html(string $name, string $label): self
    {
        // Room for texts of the old CMS with images inside them.
        return new self($name, $label, 'html', ['string', 'max:2000000'], 'Teksten');
    }

    public static function image(string $name, string $label, bool $required = false, string $section = "Foto's"): self
    {
        return new self($name, $label, 'image', Images::rules(), $section, null, $required);
    }

    /** Its value is '1' or ''. */
    public static function checkbox(string $name, string $label, string $section = ''): self
    {
        return new self($name, $label, 'checkbox', ['in:1'], $section);
    }

    /** Its value never goes to the browser, and empty means that it stays as it is. */
    public static function password(string $name, string $label, string $section = '', ?string $hint = null, bool $required = false, bool $saved = true): self
    {
        return new self($name, $label, 'password', ['string', 'max:255'], $section, $hint, $required, saved: $saved);
    }

    /** A code of MFA, only checked. */
    public static function code(string $name, string $label): self
    {
        return new self($name, $label, 'text', ['string', 'max:50'], required: true, saved: false);
    }

    public static function number(string $name, string $label): self
    {
        return new self($name, $label, 'number', ['integer', 'between:1,999'], required: true);
    }

    /** The last part of an address; the form fills it in from the title. */
    public static function slug(): self
    {
        return new self('slug', 'URL', 'slug', ['string', 'max:255', 'regex:~^[^/?#%\\\\\s]+$~u', 'not_in:.,..'], '',
            'Het laatste deel van het adres. Wijzig dit niet bij een bestaande pagina: Google en andere sites kennen het oude adres.', true);
    }

    /** @param  array<int, string>  $options */
    public static function select(string $name, string $label, array $options): self
    {
        return new self($name, $label, 'select', ['integer'], required: true, options: $options);
    }

    /** @param  array<string, string>  $options */
    public static function choice(string $name, string $label, array $options, string $section = '', ?string $hint = null): self
    {
        return new self($name, $label, 'select', ['in:'.implode(',', array_keys($options))], $section, $hint, options: $options);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'type' => $this->type,
            'section' => $this->section,
            'hint' => $this->hint,
            'required' => $this->required,
            'options' => array_map(
                static fn (int|string $id, string $label): array => ['value' => (string) $id, 'label' => $label],
                array_keys($this->options),
                array_values($this->options),
            ),
        ];
    }
}
