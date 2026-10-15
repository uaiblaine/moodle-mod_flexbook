# BC_pack_value_unchecked: a non-numeric value for a numeric column is cast instead of rejecting the row.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                case 'I':
                    if (is_bool($value) || !is_numeric($value)) {~;
    $to = q~                case 'I':
                    if (false) {~;
}
s/\Q$from\E/$to/;
