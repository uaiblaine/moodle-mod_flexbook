# RSB_set_rewrites_unchanged: A named value is written again when it did not change.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if ((string) $this->rows[$name]->value === $value) {
                return;
            }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
