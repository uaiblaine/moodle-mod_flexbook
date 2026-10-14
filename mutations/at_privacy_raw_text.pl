# AT_privacy_raw_text: The exported text keeps @@PLUGINFILE@@.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                    'text1' => $texts['text1'],~;
    $to = q~                    'text1' => $data->text1,~;
}
s/\Q$from\E/$to/;
