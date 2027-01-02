# FDF_item_id_cast_not_checked: The item id is cast to a number without being checked first.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    if (!is_string($itemid) && !is_int($itemid) || !ctype_digit((string) $itemid)) {
        send_file_not_found();
    }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
