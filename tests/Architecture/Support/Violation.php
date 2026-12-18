<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support;

/**
 * One finding of a rule being broken. Its `weight` is how much it adds to the baseline value of its
 * key: 1 for ordinary rules, the counted calls for max-calls rules. The baseline key deliberately
 * excludes the line number so that unrelated edits in a file do not churn the baseline.
 */
final readonly class Violation {
    public function __construct(
        public string $rule_id,
        public string $file,
        public int $line,
        public string $detail,
        public int $weight = 1,
        public ?string $key_detail = null,
    ) {
    }

    /**
     * Line-independent key used inside the baseline for this rule: `file|key_detail` (or `file|detail`
     * when no key_detail is set).
     */
    public function key(): string {
        return $this->file . '|' . ( $this->key_detail ?? $this->detail );
    }

    /**
     * Globally unique key: `rule_id|file|detail`.
     */
    public function full_key(): string {
        return $this->rule_id . '|' . $this->key();
    }

    public function describe(): string {
        return sprintf( '%s:%d — %s', $this->file, $this->line, $this->detail );
    }
}
