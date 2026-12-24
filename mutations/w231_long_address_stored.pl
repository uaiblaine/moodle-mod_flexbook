# W231_long_address_stored: an address longer than its column is written.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~core_text::strlen($row[$field]) > self::MAXLENGTH~;
    $to = q~false~;
}
s/\Q$from\E/$to/;
