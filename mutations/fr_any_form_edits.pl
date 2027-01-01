# FR_any_form_edits: the flexbook form of any type may open an existing interaction.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $refused = $registered !== null && $registered !== static::class;~;
    $to = q~            $refused = false;~;
}
s/\Q$from\E/$to/;
