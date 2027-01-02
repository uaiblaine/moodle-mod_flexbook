# FDE_item_id_not_validated: A non-numeric item id is no longer refused where it is read.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    if (!is_string($itemid) && !is_int($itemid) || !ctype_digit((string) $itemid)) {
        send_file_not_found();
    }
    $itemid = (int) $itemid;~;
    $to = q~~;
}
s/\Q$from\E/$to/;
