# FDA_owned_area_served_inline: only the public area is sent as an attachment.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    return flexbook_is_user_owned_filearea($filearea) || $filearea === 'public';~;
    $to = q~    return $filearea === 'public';~;
}
s/\Q$from\E/$to/;
