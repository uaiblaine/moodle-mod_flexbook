# FDB_public_area_served_inline: the public area is not sent as an attachment.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    return flexbook_is_user_owned_filearea($filearea) || $filearea === 'public';~;
    $to = q~    return flexbook_is_user_owned_filearea($filearea);~;
}
s/\Q$from\E/$to/;
