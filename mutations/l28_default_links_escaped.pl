# L28_default_links_escaped: the links in the instructions of the defaults stay with the original course.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~new backup_flexbook_json_element('advanced')~;
    $to = q~'advanced'~;
}
s/\Q$from\E/$to/;
