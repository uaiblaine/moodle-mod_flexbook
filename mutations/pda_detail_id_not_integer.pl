# PDA_detail_id_not_integer: A posted detail is accepted under any id, a fraction included.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!is_int($id) || $id <= 0) {
            return null;
        }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
