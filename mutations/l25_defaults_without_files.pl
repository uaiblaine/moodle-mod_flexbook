# L25_defaults_without_files: the backup leaves out the files of the default end screen.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $flexbooksetting->annotate_files('mod_flexbook', 'endscreentext', null, $coursecontextid);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
