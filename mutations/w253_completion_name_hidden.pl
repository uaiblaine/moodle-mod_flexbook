# W253_completion_name_hidden: the completion button loses its name with its visible text.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~.path-mod-flexbook.kidtheme #message #title #completiontoggle span:not(.visually-hidden) {~;
    $to = q~.path-mod-flexbook.kidtheme #message #title #completiontoggle span {~;
}
s/\Q$from\E/$to/;
