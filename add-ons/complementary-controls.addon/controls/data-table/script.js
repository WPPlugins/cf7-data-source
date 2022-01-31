// Data table integration
document.addEventListener('cf7-recordset', function (evt) {
    var $ = jQuery,
        recordset_id = evt.detail['recordset-id'],
        recordset_data = evt.detail['recordset-data'];

    $.fn.dataTableExt.sErrMode = "throw";

    $('[data-recordset="'+recordset_id+'"]').each(function(){
        try{
            var e = $(this),
                columns,
                settings = {
                    'autoWidth'     : e.data('autowidth') || false,
                    'lengthChange'  : e.data('lengthchange') || false,
                    'ordering'      : e.data('ordering') || false,
                    'paging'        : e.data('paging') || false,
                    'scrollX'       : e.data('scrollx') || false,
                    'scrollY'       : e.data('scrolly') || ''
                };

            settings['data'] = recordset_data;
            settings['columns'] = [];

            columns = e.data('columns');
            for(let i in columns)
            {
                settings['columns'].push(
                    {
                        'title' : columns[i][0],
                        'data'  : columns[i][1]
                    }
                );
            }

            if(e.data('language')) settings['language'] = {'url': e.data('language')};

            e.html('<table style="width:100%;"></table>');
            e.find('table').DataTable(settings);
        } catch(err) {
            e.html('');
            console.log(err);
        }
    });
});
