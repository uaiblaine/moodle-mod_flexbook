# L14_report_box_unnamed: the box of a page in the report has no name.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~aria-label="{{#str}}completed, mod_interactivevideo{{/str}}: {{title}}"~;
    $to = q~~;
}
s/\Q$from\E/$to/;
