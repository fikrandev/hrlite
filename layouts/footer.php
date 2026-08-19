</div> <!-- End of Page Content -->
</main> <!-- End of Main Content -->
</div> <!-- End of Flex Container -->

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    $(document).ready(function () {
        // Toggle Sidebar
        $('#toggle-sidebar').click(function () {
            $('#sidebar').toggleClass('w-72 w-20');
            $('#main-content').toggleClass('ml-72 ml-20');

            // Hide/Show text in sidebar based on state
            if ($('#sidebar').hasClass('w-20')) {
                $('.sidebar-item span, .sidebar-item i.fa-angle-right, aside nav p, aside .p-6 h2, aside .p-6 span').hide();
                $('.sidebar-item').addClass('justify-center');
                $('.sidebar-item i').removeClass('mr-3');
            } else {
                $('.sidebar-item span, .sidebar-item i.fa-angle-right, aside nav p, aside .p-6 h2, aside .p-6 span').fadeIn();
                $('.sidebar-item').removeClass('justify-center');
            }
        });

        // Loading state on form submit
        $('form').on('submit', function () {
            if (!$(this).data('ajax') && !$(this).hasClass('no-load')) {
                $('#loading-overlay').css('display', 'flex');
            }
        });

        // Loading state on navigation click (same-origin only).
        $('a').on('click', function (e) {
            const href = $(this).attr('href');
            if (!href || href === '#' || href.startsWith('javascript:')) {
                return;
            }

            if ($(this).attr('target') || $(this).hasClass('no-load')) {
                return;
            }

            let linkUrl = null;
            try {
                linkUrl = new URL(href, window.location.href);
            } catch (err) {
                return;
            }

            if (linkUrl.origin !== window.location.origin) {
                return;
            }

            $('#loading-overlay').css('display', 'flex');
            // Safety fallback: hide loader if browser keeps current page (request blocked/failed).
            setTimeout(() => {
                $('#loading-overlay').css('display', 'none');
            }, 12000);
        });
    });

    /**
     * Custom Confirmation Dialog
     */
    function confirmDialog(title, message, type, confirmText, callback) {
        const icons = {
            'danger': 'fa-triangle-exclamation',
            'warning': 'fa-circle-exclamation',
            'info': 'fa-circle-question'
        };
        const icon = icons[type] || icons['info'];

        const html = `
        <div id='custom-confirm' class='fixed inset-0 z-[110] flex items-center justify-center p-4 bg-black/40 backdrop-blur-sm animate-fade-in'>
            <div class='bg-white rounded-[2.5rem] shadow-2xl overflow-hidden max-w-sm w-full animate-scale-up border border-gray-100 transform transition-all'>
                <div class='bg-blue-500 p-8 text-center'>
                    <i class='fas ${icon} text-6xl text-white'></i>
                </div>
                <div class='p-10 text-center'>
                    <h3 class='text-xl font-bold text-gray-800 mb-2'>${title}</h3>
                    <p class='text-gray-500 mb-8 leading-relaxed font-medium text-sm'>${message}</p>
                    <div class='flex space-x-3'>
                        <button onclick="$('#custom-confirm').remove()" class='flex-1 py-3 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-xl transition-all active:scale-95 text-xs font-bold uppercase'>
                            BATAL
                        </button>
                        <button id='confirm-yes' class='flex-1 py-3 bg-blue-500 hover:bg-blue-600 text-white font-bold rounded-xl shadow-lg shadow-blue-500/20 transition-all active:scale-95 text-xs font-bold uppercase'>
                            ${confirmText || 'IYA, LANJUT'}
                        </button>
                    </div>
                </div>
            </div>
        </div>`;

        $('body').append(html);
        $('#confirm-yes').focus();
        $('#confirm-yes').click(function () {
            $('#custom-confirm').remove();
            if (callback) callback();
        });
    }
</script>
</body>

</html>
