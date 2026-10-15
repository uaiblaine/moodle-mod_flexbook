# BD_pack_char_length_unchecked: a string longer than its char column is passed to the insert.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                    if ($column->max_length > 0 && \core_text::strlen((string) $value) > (int) $column->max_length) {~;
    $to = q~                    if (false) {~;
}
s/\Q$from\E/$to/;
