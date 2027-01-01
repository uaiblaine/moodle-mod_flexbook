# FR_base_form_open: base_form itself, which declares no field, may open or create an interaction.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $refused = static::class === self::class;~;
    $to = q~        $refused = false;~;
}
s/\Q$from\E/$to/;
