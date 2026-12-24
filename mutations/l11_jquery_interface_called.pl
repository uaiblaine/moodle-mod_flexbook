# L11_jquery_interface_called: a script calls Bootstrap's jQuery interface.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        hideTooltips($(this));
    });
~;
    $to = q~        $(this).tooltip('hide');
    });
~;
}
s/\Q$from\E/$to/;
