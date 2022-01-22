jQuery(function(){
    var $ = jQuery;
    if('select2' in $.fn)
    {
        $('[data-cf7-ds-select2]').select2();
        $(document).on('change', '[data-cf7-ds-select2]', function(evt, param){
            if(typeof param != 'undefined' && param == 'cf7-ds-fill') $(this).select2();
        });
    }
});