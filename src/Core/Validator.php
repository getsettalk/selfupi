<?php

declare(strict_types=1);

namespace SelfUpi\Core;

use SelfUpi\Support\Money;

/**
 * Rule-based validator used by every form and every API endpoint.
 *
 * Rules: required, string, email, url, https_url, int, numeric, amount, bool,
 *        min:n, max:n, between:a,b, length:n, minlen:n, maxlen:n, in:a,b,c,
 *        regex:/…/, upi_id, utr, order_id, confirmed, nullable, trim, lower, slug
 */
final class Validator
{
    /** @var array<string, array<int, string>> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $valid = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     * @param array<string, string> $messages
     */
    public function __construct(
        private readonly array $data,
        private readonly array $rules,
        private readonly array $messages = []
    ) {
        $this->validate();
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     * @param array<string, string> $messages
     */
    public static function make(array $data, array $rules, array $messages = []): self
    {
        return new self($data, $rules, $messages);
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    public function fails(): bool
    {
        return !$this->passes();
    }

    /** @return array<string, array<int, string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @return array<string, string> field => first error */
    public function firstErrors(): array
    {
        $out = [];

        foreach ($this->errors as $field => $messages) {
            $out[$field] = $messages[0];
        }

        return $out;
    }

    public function firstError(): ?string
    {
        foreach ($this->errors as $messages) {
            return $messages[0];
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function validated(): array
    {
        return $this->valid;
    }

    public function value(string $field, mixed $default = null): mixed
    {
        return $this->valid[$field] ?? $default;
    }

    private function validate(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $rules = array_filter(array_map('trim', explode('|', $ruleString)));
            $value = $this->data[$field] ?? null;

            if (is_string($value) && in_array('trim', $rules, true)) {
                $value = trim($value);
            }

            if (is_string($value) && in_array('lower', $rules, true)) {
                $value = mb_strtolower($value);
            }

            $nullable = in_array('nullable', $rules, true);
            $required = in_array('required', $rules, true);
            $isEmpty = $value === null || $value === '' || (is_array($value) && $value === []);

            if ($isEmpty) {
                if ($required) {
                    $this->addError($field, 'required', 'This field is required.');

                    continue;
                }

                if ($nullable) {
                    $this->valid[$field] = null;
                }

                continue;
            }

            foreach ($rules as $rule) {
                if (in_array($rule, ['required', 'nullable', 'trim', 'lower'], true)) {
                    continue;
                }

                [$name, $argument] = array_pad(explode(':', $rule, 2), 2, null);
                $result = $this->applyRule((string) $name, $argument, $field, $value);

                if ($result === null) {
                    continue 2; // rule failed, stop checking this field
                }

                $value = $result;
            }

            $this->valid[$field] = $value;
        }
    }

    /** @return mixed|null null signals failure */
    private function applyRule(string $name, ?string $argument, string $field, mixed $value): mixed
    {
        switch ($name) {
            case 'string':
                if (!is_string($value)) {
                    return $this->addError($field, 'string', 'Must be text.');
                }

                return $value;

            case 'bool':
                if (is_bool($value)) {
                    return $value;
                }

                if (is_string($value) && in_array(mb_strtolower($value), ['1', '0', 'true', 'false', 'on', 'off', 'yes', 'no'], true)) {
                    return in_array(mb_strtolower($value), ['1', 'true', 'on', 'yes'], true);
                }

                if (is_int($value) && in_array($value, [0, 1], true)) {
                    return $value === 1;
                }

                return $this->addError($field, 'bool', 'Must be true or false.');

            case 'int':
                if (is_int($value)) {
                    return $value;
                }

                if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
                    return (int) $value;
                }

                return $this->addError($field, 'int', 'Must be a whole number.');

            case 'numeric':
                if (!is_numeric($value)) {
                    return $this->addError($field, 'numeric', 'Must be a number.');
                }

                return $value + 0;

            case 'amount':
                // Rupees with at most two decimals; returned as integer paise.
                $raw = is_string($value) ? trim($value) : $value;

                if (is_float($raw) || is_int($raw)) {
                    $raw = number_format((float) $raw, 2, '.', '');
                }

                if (!is_string($raw) || preg_match('/^\d{1,9}(\.\d{1,2})?$/', $raw) !== 1) {
                    return $this->addError($field, 'amount', 'Enter a valid amount with up to 2 decimals.');
                }

                return Money::toPaise($raw);

            case 'email':
                $email = filter_var((string) $value, FILTER_VALIDATE_EMAIL);

                if ($email === false || mb_strlen((string) $value) > 190) {
                    return $this->addError($field, 'email', 'Enter a valid email address.');
                }

                return mb_strtolower((string) $email);

            case 'url':
            case 'https_url':
                $url = filter_var((string) $value, FILTER_VALIDATE_URL);

                if ($url === false) {
                    return $this->addError($field, 'url', 'Enter a valid URL.');
                }

                $scheme = mb_strtolower((string) parse_url((string) $url, PHP_URL_SCHEME));

                if ($name === 'https_url' && $scheme !== 'https') {
                    return $this->addError($field, 'https_url', 'URL must start with https://');
                }

                if (!in_array($scheme, ['http', 'https'], true)) {
                    return $this->addError($field, 'url', 'Only http and https URLs are allowed.');
                }

                return (string) $url;

            case 'upi_id':
                // handle@psp — letters, digits, dot, hyphen, underscore
                if (preg_match('/^[a-zA-Z0-9](?:[a-zA-Z0-9._-]{1,48})@[a-zA-Z][a-zA-Z0-9]{1,30}$/', (string) $value) !== 1) {
                    return $this->addError($field, 'upi_id', 'Enter a valid UPI ID, e.g. name@okaxis');
                }

                return (string) $value;

            case 'utr':
                $utr = strtoupper(preg_replace('/\s+/', '', (string) $value) ?? '');

                if (preg_match('/^[A-Z0-9]{8,24}$/', $utr) !== 1) {
                    return $this->addError($field, 'utr', 'UTR must be 8 to 24 letters or digits.');
                }

                return $utr;

            case 'order_id':
                if (preg_match('/^ORD[A-Z0-9]{12}$/', (string) $value) !== 1) {
                    return $this->addError($field, 'order_id', 'Not a valid order id.');
                }

                return (string) $value;

            case 'slug':
                if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', (string) $value) !== 1) {
                    return $this->addError($field, 'slug', 'Use lowercase letters, numbers and hyphens.');
                }

                return (string) $value;

            case 'min':
                if (is_numeric($value) && (float) $value < (float) $argument) {
                    return $this->addError($field, 'min', 'Must be at least ' . $argument . '.');
                }

                return $value;

            case 'max':
                if (is_numeric($value) && (float) $value > (float) $argument) {
                    return $this->addError($field, 'max', 'Must not be more than ' . $argument . '.');
                }

                return $value;

            case 'between':
                [$low, $high] = array_pad(explode(',', (string) $argument), 2, '0');

                if (is_numeric($value) && ((float) $value < (float) $low || (float) $value > (float) $high)) {
                    return $this->addError($field, 'between', 'Must be between ' . $low . ' and ' . $high . '.');
                }

                return $value;

            case 'minlen':
                if (mb_strlen((string) $value) < (int) $argument) {
                    return $this->addError($field, 'minlen', 'Must be at least ' . $argument . ' characters.');
                }

                return $value;

            case 'maxlen':
                if (mb_strlen((string) $value) > (int) $argument) {
                    return $this->addError($field, 'maxlen', 'Must be at most ' . $argument . ' characters.');
                }

                return $value;

            case 'length':
                if (mb_strlen((string) $value) !== (int) $argument) {
                    return $this->addError($field, 'length', 'Must be exactly ' . $argument . ' characters.');
                }

                return $value;

            case 'in':
                $options = explode(',', (string) $argument);

                if (!in_array((string) $value, $options, true)) {
                    return $this->addError($field, 'in', 'Choose one of: ' . implode(', ', $options) . '.');
                }

                return (string) $value;

            case 'regex':
                if (preg_match((string) $argument, (string) $value) !== 1) {
                    return $this->addError($field, 'regex', 'Not in the expected format.');
                }

                return $value;

            case 'confirmed':
                $other = $this->data[$field . '_confirmation'] ?? null;

                if (!is_string($other) || !hash_equals((string) $value, $other)) {
                    return $this->addError($field, 'confirmed', 'The two entries do not match.');
                }

                return $value;

            case 'no_control':
                if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', (string) $value) === 1) {
                    return $this->addError($field, 'no_control', 'Contains characters that are not allowed.');
                }

                return $value;

            default:
                throw new \InvalidArgumentException('Unknown validation rule: ' . $name);
        }
    }

    /** Always returns null; the caller reads that as "this rule failed". */
    private function addError(string $field, string $rule, string $fallback): mixed
    {
        $this->errors[$field][] = $this->messages[$field . '.' . $rule]
            ?? $this->messages[$field]
            ?? $fallback;

        return null;
    }
}
