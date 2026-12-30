(function($) {

    //variables
    var user_id = site_js.user_id;

    //mobile nav toggle
    $('.nav-container').on('click', function() {
        /*if($('body').hasClass('is-active')) {
            setTimeout(function() {
                $('body').removeClass('is-active');
            },300)
        } else {
            $('body').addClass('is-active');
        }*/
        $('.nav-toggle, header, nav').toggleClass('is-active');
        console.log('toggle');
    });    

    /*$(document).on('click', 'body.is-active #Main', function() {
        setTimeout(function() {
                $('body').removeClass('is-active');
        }, 300);
        
        $('.nav-toggle, header, nav').removeClass('is-active');
    });*/
    
    function isEmail(email) {
        var regex = /^([a-zA-Z0-9_.+-])+\@(([a-zA-Z0-9-])+\.)+([a-zA-Z0-9]{2,4})+$/;
        return regex.test(email);
    }

    function onlyLettersAndNumbers(str) {
        return /^[A-Za-z0-9-]*$/.test(str);
    }

    function getParameterByName(name) {
        name = name.replace(/[\[]/, "\\\[").replace(/[\]]/, "\\\]");
        var regexS = "[\\?&]" + name + "=([^&#]*)";
        var regex = new RegExp(regexS);
        var results = regex.exec(window.location.search);
        if(results == null)
        return "";
        else
        return decodeURIComponent(results[1].replace(/\+/g, " "));
    }  

    $(document).on('submit','#login',function(e) {
        e.preventDefault();
        $('.action-login .action-errors').html('');
        var email = $('#login-email').val();
        if(!isEmail(email)) {
            $('.action-login .action-errors').append('<p>Please provide a valid email</p>');
        } else {
            $('#emailsentto').text(email);
            $('.action-login').fadeOut();
            $('.error-notice').remove();
            $('#login-code-input').val('');
            $('.action-processing').fadeIn();
            
            $.ajax({
                url: site_js.ajax_url,
                type: 'post',
                data: {
                    'action': 'send_login_code',
                    'email' : email,
                    
                }, error: function(xhr) {
                    $('.action-processing').stop(true,true).hide();
                    $('.action-login').stop(true,true).show().find('.action-errors').text(xhr.responseJSON?.data || 'Please try again.');
                }, success: function( data ) {
                    $('.action-processing').fadeOut();
                    setTimeout(() => {
                        $('.action-code').addClass('is-active').fadeIn();
                    }, 300);
                }
            });
        }
       
    });

    $(document).on('click','.backtologin',function() {
        $('.action-code').fadeOut();
        $('.action-code').removeClass('is-active').fadeOut();
        setTimeout(() => {
            $('.action-login').addClass('is-active').fadeIn();
        }, 500);
    });

    function checkForEmptyDetails() {
        $('.reminders .reminder .detail').each(function() {
            if($(this).find('.note').text() == '' && ($(this).find('.tag').hasClass('placeholder') || $(this).find('.tag').hasClass('none')) && $(this).text() == '') {
                $(this).addClass('empty');
            } else {
                $(this).removeClass('empty');
            }
        });
    }

    if($('.reminders').length) {
        if(!$('.reminders .reminder').length) {
            $('.edit-reminders').hide();
            $('.noreminders').show();
        } else {
            checkForEmptyDetails();
        }
    }

    
    $(document).on('submit','#login-code',function(e) {
        e.preventDefault();
        $('.action-code .action-errors').html('');
        var code = $('#login-code-input').val();
        if(code == '') {
            $('.action-code .action-errors').append('<p>Please provide a valid code or <span class="backtologin has-cursor">go back to enter your email</span>.</p>');
        } else {
            $.ajax({
                url: site_js.ajax_url,
                type: 'post',
                data: {
                    'action': 'check_login_code',
                    'login_code' : code,
                    
                }, error: function(xhr) {
                    $('.action-processing').stop(true,true).hide();
                    $('.action-code').stop(true,true).show().find('.action-errors').text(xhr.responseJSON?.data || 'Please try again.');
                }, success: function( data ) {
                    var response = JSON.parse(data);
                    if(response.code_status == 'invalid') {
                        $('.action-code .action-errors').html('<p>Your code was invalid. Please provide a valid code or <span class="backtologin has-cursor">go back to enter your email</span>.</p>');
                    } else {
                        if(response.user_status == 'error') {
                            $('.action-code .action-errors').html('<p>Your code was valid but we encountered an error. '+response.user_status+'</p>');
                        } else {
                            if(response.post_status == 'error') {
                                $('.action-code .action-errors').html('<p>Your account was created by we encountered an error. '+response.post_status+'</p>');
                            } else {
                                $('.action-code .action-errors').html('<p>Success, logging you in...</p>');
                                window.location.href = response.user_url;
                            }
                        }
                    }
                }
            });
        }
       
    });


    //Autosubmit form when code is in url
    if ($('#login-code').length && getParameterByName('login-code').length > 0) {
        var cleanLogin = new URL(window.location.href);
        cleanLogin.searchParams.delete('login-code');
        window.history.replaceState(null, '', cleanLogin);
        $('#login-code').trigger('submit');
    }

    if($('.homepage-conditional-login-link').length) {
        if(user_id > 0) {
            $('.homepage-conditional-login-link').text("Go to "+site_js.display_name+"'s Reminders");
        }
    }

    //Update nav items
    
    if(user_id > 0) {
        $('.menu .login-link a').text('My Reminders');
        $('.menu .logout-link a').attr('href',site_js.logout_link);
    } else {
        $('.menu .logged-in-only').remove();
        $('.menu .logout-link').remove();
    }

    //profile field page name ajax
    //setup before functions
    var url_timer; 
    var email_timer;                //timer identifier
    var typing_timeout = 1000;  //time in ms, 5 seconds for example
    
    //on keyup, start the countdown
    $('#email').on('keyup', function () {
        clearTimeout(email_timer);
        email_timer = setTimeout(check_email_validity, typing_timeout);
    });
    //on keydown, clear the countdown 
    $('#email').on('keydown', function () {
        clearTimeout(email_timer);
    });

    function check_email_validity() {
        var email = $('#email').val();
        if(!isEmail(email)) {
            $('.email-error').addClass('is-active').text('Please enter a valid email');
            $('#profile-form').addClass('has-errors');
        } else {
            $('.email-error').removeClass('is-active').text('');
            $('#profile-form').removeClass('has-errors');
        }
    }

    //on keyup, start the countdown
    $('#profile-url').on('keyup', function () {
        clearTimeout(url_timer);
        url_timer = setTimeout(check_the_profile_url, typing_timeout);
    });
    //on keydown, clear the countdown 
    $('#profile-url').on('keydown', function () {
        clearTimeout(url_timer);
    });

    //user is "finished typing," do something
    function check_the_profile_url () {
        //do something
        $('#profile-url').parent().removeClass('is-success').removeClass('is-error').addClass('is-loading');
        $('.profile-page-name-error').removeClass('is-active').text('');
        var profile_url = $('#profile-url').val().toLowerCase();
        var current_url = $('#profile-url').attr('data-current-url');
        if(onlyLettersAndNumbers(profile_url)) {
            $.ajax({
                url: site_js.ajax_url,
                type: 'post',
                data: {
                    nonce: site_js.profile_nonce,
                    'action': 'check_profile_url',
                    'profile_url' : profile_url,
                    'current_url' : current_url,
                    
                }, success: function( data ) {
                    var response = JSON.parse(data);
                    if(response.error !== 'false') {
                        $('#profile-url').parent().removeClass('is-loading').addClass('is-error');
                        $('.profile-page-name-error').addClass('is-active').text(response.error);
                        $('#profile-form').addClass('has-errors');

                    } else {
                        $('#profile-url').parent().removeClass('is-loading').addClass('is-success');
                        $('#profile-url').addClass('success');
                        $('#profile-form').removeClass('has-errors');
                        $('.update-page-name-desc').text(profile_url);
                    }
                }
            });
        } else {
            $('#profile-url').parent().removeClass('is-loading').addClass('is-error');
            $('.profile-page-name-error').addClass('is-active').text('Use only letters and numbers');
            $('#profile-form').addClass('has-errors');
        }
    }

    
    $('#share-code').bind('keyup', function(e) {
        //on letter number
        if(onlyLettersAndNumbers($('#share-code').val())) {
            $('#profile-form').removeClass('has-errors');
            $('.share-code-error').removeClass('is-active');
            $('.update-share-name').text($('#share-code').val());
        } else {
            $('#profile-form').addClass('has-errors');
            $('.share-code-error').addClass('is-active').text('Use only letters and numbers');
        }
    });

    $(document).on('submit','#profile-form',function(e) {
        e.preventDefault();
        if($(this).hasClass('has-errors')) {
            $('.form-errors').html('<div class="error-notice">There are errors in your profile.</div>');
        } else {
            var display_name = $('#name').val();
            var email = $('#email').val();
            var profile_url = $('#profile-url').val();
            var share_code = $('#share-code').val();
            var timezone = $('#timezone').val();
            var profile_image_id = $('#profile_image_id').val();
            $.ajax({
                url: site_js.ajax_url,
                type: 'post',
                data: {
                    nonce: site_js.profile_nonce,
                    'action': 'save_profile',
                    'display_name' : display_name,
                    'email' : email,
                    'profile_url' : profile_url,
                    'share_code' : share_code,
                    'timezone' : timezone,
                    delivery_hour: $('#delivery-hour').val(),
                    'profile_image_id' : profile_image_id,
                }, error: function(xhr) {
                    $('.form-errors').text(xhr.responseJSON?.data || 'Refresh and try saving again.');
                    window.scrollTo(0,0);
                }, success: function( data ) {
                    var response = JSON.parse(data);
                    if(response.page_url !== false) {
                        //$('.form-errors').html('<div class="error-notice">Profile updated!</div>');
                        window.location.href = response.page_url;
                    } else {
                        window.scrollTo(0, 0);
                        $('.form-errors').html('<div class="error-notice">There was an error saving your profile. Please reload and try again.</div>');
                    }
                }
            });
        }
       
    });

    //avatar
    $('#avatar').on('change', function(event) {
        $('#profile_image').addClass('is-loading');
		files = event.target.files;
		var cont = $(this).attr('data-cont');
		var name = $(this).attr('name');

		var data = new FormData();
		$.each(files, function(key, value)
		{
			data.append(key, value);
		});

		data.append('action', 'update_user_avatar' );
        data.append('nonce', site_js.profile_nonce);
		data.append('type', $(this).data('type'));

		//$(cont).html('<img src="/assets/images/preloader.gif" />');

		$.ajax({
            url: site_js.ajax_url,
			type: "POST",             // Type of request to be send, called as method
			data: data, // Data sent to server, a set of key/value pairs (i.e. form fields and values)
			
			contentType: false,       // The content type used when sending data to the server.
			cache: false,             // To unable request pages to be cached
			processData:false,        // To send DOMDocument or non processed data file it is set to false
			success: function(data) {
                $('#profile_image').removeClass('is-loading');
				var response = JSON.parse(data);
                if(response.status == 'ok') {
                    $('.avatar-error').removeClass('is-active').text('');
                    $('#profile_image').html('<img src="'+response.src+'" />');
                    $('#profile_image_id').val(response.attachment_id);
                    $('.delete-profile-photo').addClass('is-active');
                } else {
                    $('.avatar-error').addClass('is-active').text('There was an error uploading your image');
                }
			},
			error: function(jqXHR, textStatus, errorThrown) {
				// Handle errors here
				console.log('ERRORS: ' + textStatus);
                $('#profile_image').removeClass('is-loading');
				$('.avatar-error').addClass('is-active').html('There was an error uploading your image');
			}
		});
	
	});

    //delete profile pic
    $(document).on('click','.delete-profile-photo',function() {
        $('#profile_image').html('');
        $('#profile_image_id').val('');
        $(this).removeClass('is-active');
    });

    //copy share link
    $(document).on('click','.share-link .copy', function() {
        $(this).addClass('copied');
        setTimeout(function() {
            $('.share-link .copy').removeClass('copied');
        },100);
        var text_to_copy = $('#share-link').text();
        console.log(text_to_copy);
        if (!navigator.clipboard){
            var text_to_copy = $('#share-link').text();
            var tempTextarea = $('<textarea>');
            $('body').append(tempTextarea);
            tempTextarea.val(text_to_copy).select();
            document.execCommand('copy');
            tempTextarea.remove();
        } else{
            navigator.clipboard.writeText(text_to_copy);
        } 
        
    });

    $(document).on('click','.close-notification',function() {
        $(this).parent().fadeOut().remove();
    });

    $(document).on('click','#add-reminder',function() {
        if($('.reminder-form').hasClass('is-active')) {
            $('.reminder-form').removeClass('is-active');
            $(this).text('Add Reminder');
            
            
            if($( '#tag' ).autocomplete( "instance" ) !== undefined) {
                $( '#tag' ).autocomplete( "destroy" );
            }
            if(!$('.reminders .reminder').length) {
                $('.noreminders').show();
            } else {
                $('.edit-reminders').show();
            }
            //window.location.href = window.location.href;
        } else {
            $('.tag-btn[data-tag="All"]').trigger('click');
            $('#undo-reminders').empty();
            $('.reminder-form').addClass('is-active');
            $('.edit-reminders').hide();
            $(this).text('Cancel');
            if(!$('.reminders .reminder').length) {
                $('.noreminders').hide();
            }
        }
    });

    $(document).on('change','#input_1_1',function() {
        $('#gform_1').attr('data-type',$('#input_1_1').val());
    });

    //show form on page load if there are errrors
    if($('.gform_validation_errors').length) {
        $('#add-reminder').trigger('click');
    }

    var sortList = '';
    $(document).on('click','.edit-reminders',function() {
        $('#reminder-search').val('').trigger('input');
        $('#undo-reminders').empty();
        $('.row-editor [data-field=annual]').trigger('change');
        $('.hidden-reminder').removeClass('hidden-reminder').addClass('showing-reminder');
        $('.tag-btn.is-active').removeClass('is-active');
        $( '.reminder-summary' ).addClass('is-editing');
        if($('.reminders .reminder').length < 5) {
            $('.done-editing.bottom-editor').hide();
        }
        $( '.reminder-summary .reminders .note').each(function() {
            if($(this).find('a').length) {
                $(this).find('a').each(function() {
                    var href = $(this).attr('href');
                    $(this).replaceWith(function() { 
                        return href;
                    });
                });
            }
        });
        $( '.reminder-summary .reminders .note').attr('contenteditable',true);
        $( '.reminder-summary .reminders .all-reminders' ).sortable({ disabled: false,  helper: "clone", handle: '.handle',
            placeholder: "sortable-placeholder",
            forcePlaceholderSize: true,
            update: function(event, ui) {
                sortList = $(this).sortable('toArray', {attribute: 'data-id'});    
            } 
        });
    });

    $(document).on('click', '.is-editing .send-test-email', function () {
        var button = $(this);
        var row = button.closest('.reminder');
        var push = button.hasClass('send-test-push');
        if (push && !window.confirm('Send this saved reminder and its notes to all your enabled devices?')) return;
        var status = button.siblings('.test-email-status');
        button.prop('disabled', true);
        status.text('Sending test…');
        $.ajax({
            url: site_js.ajax_url,
            method: 'POST',
            dataType: 'json',
            data: {
                action: push ? 'fogbrain_test_push' : 'fogbrain_test_email',
                nonce: $('#fogbrain_nonce').val(),
                id: row.attr('data-id'),
                token: row.attr('data-token')
            }
        }).done(function (response) {
            status.text(response.data || 'Could not confirm the test alert.');
        }).fail(function (xhr) {
            status.text(xhr.responseJSON?.data || 'Could not confirm the test alert. Check before retrying.');
        }).always(function () {
            button.prop('disabled', false);
        });
    });

    function updateWeekly(container) {
        var row = container.is('.reminder');
        var tag = container.find(row ? '.tag' : '#tag').val() || '';
        var phrase = row ? container.find('[data-field=phrase]').val()
            : ($('#reminder-review').prop('hidden') ? $('#prompt').val() : $('#review-phrase').val());
        var sober = tag.trim().toLowerCase() === 'sobriety' || /\b(sober|sobriety)\b/i.test(phrase);
        container.find('.sober-week').prop('hidden', !sober);
    }

    $(document).on('input change', '#prompt,#review-phrase,#tag,.reminder .tag,.row-editor [data-field=phrase]', function() {
        updateWeekly($(this).closest('#reminder-form,.reminder'));
    });

    function notificationPreferences(container) {
        updateWeekly(container);
        var prefs = {};
        ['email','push'].forEach(function(channel) {
            ['7','1','0','weekly'].forEach(function(kind) {
                var input = container.find('.'+channel+'-'+kind);
                prefs[channel+'_'+kind] = input.is(':checked') && !input.closest('[hidden]').length ? 1 : 0;
            });
        });
        return prefs;
    }

    function showPushReminder() {
        if (!/^#reminder-[a-f0-9-]+$/.test(location.hash)) return;
        var target = document.getElementById(location.hash.slice(1));
        if (!target) return;
        $('#reminder-search').val('');
        $('.tag-btn').removeClass('is-active');
        filterReminders();
        target.scrollIntoView({block:'center'});
    }
    window.addEventListener('hashchange', showPushReminder);
    showPushReminder();

    if (/^#notifications-[a-f0-9-]+$/.test(location.hash)) {
        var settings = $(document.getElementById(location.hash.slice(1)));
        if (settings.length) {
            $('.edit-reminders').trigger('click');
            settings.find('details.email-options').prop('open', true);
            settings.find('input').first().trigger('focus');
            settings[0].scrollIntoView({block: 'center'});
        }
    }

    function birthdayValues(container) {
        var fields = container.find('.birthday-fields');
        var active = !fields.prop('hidden') && fields.find('.birthday-toggle').is(':checked');
        var other = fields.find('[value=other]').is(':checked');
        var subject = other ? fields.find('.birthday-name').val().trim() : 'I';
        return {birthday: active ? 1 : 0, subject: active ? subject : ''};
    }

    $(document).on('change', '.birthday-fields input', function () {
        var fields = $(this).closest('.birthday-fields');
        fields.find('.birthday-options').prop('hidden', !fields.find('.birthday-toggle').is(':checked'));
        fields.find('.birthday-person').prop('hidden', !fields.find('[value=other]').is(':checked'));
    });

    function setReviewBirthday(subject) {
        var fields = $('#reminder-review .birthday-fields');
        var other = !!subject && subject.toLowerCase() !== 'i';
        fields.find('[value=' + (other ? 'other' : 'self') + ']').prop('checked', true);
        fields.find('.birthday-name').val(other ? subject : '');
        fields.find('.birthday-toggle').prop('checked', !!subject).trigger('change');
    }

    $(document).on('change', '.row-editor [data-field=annual], #review-annual', function() {
        var editor = $(this).closest('.row-editor, #reminder-review');
        editor.find('[data-field=end], #review-end').prop('disabled', this.checked);
        editor.find('.birthday-fields').prop('hidden', this.checked);
    });

    function changedEvent(row) {
        var draft = birthdayValues(row);
        var changed = false;
        row.find('.row-editor input').each(function() {
            var toggle = this.type === 'checkbox' || this.type === 'radio';
            if (toggle ? this.checked !== this.defaultChecked : this.value !== this.defaultValue) changed = true;
            if (!this.dataset.field) return;
            if (toggle) draft.annual = this.checked ? 1 : 0;
            else draft[this.dataset.field] = this.disabled ? '' : this.value;
        });
        return changed ? draft : null;
    }

    function showUndo(id) {
        var panel = $('#undo-reminders').empty();
        if (!id) return;
        var undo = $('<button type="button" class="fog-button">Undo deletion</button>').appendTo(panel);
        undo[0].scrollIntoView({block:'nearest'});
        var timer = setTimeout(function() { undo.remove(); }, 25000);
        undo.on('click',function() {
            clearTimeout(timer);
            undo.prop('disabled',true);
            $.post(site_js.ajax_url, {action:'fogbrain_undo', nonce:$('#fogbrain_nonce').val(), undo:id})
                .done(function(response) {
                    if (!response.success) return panel.text('Unable to restore reminders.');
                    $('.reminders').html(response.data).find('.reminder').addClass('showing-reminder');
                    $('.noreminders').hide();
                    $('.edit-reminders').show();
                    checkForEmptyDetails();
                    panel.empty();
                }).fail(function(xhr) { panel.text(xhr.responseJSON?.data || 'Could not restore reminders.'); });
        });
    }

    $(document).on('click','.done-editing',function(event, allowDuplicate) {
        if ($('.done-editing').attr('aria-busy') === 'true') return;
        $('.done-editing').attr('aria-busy','true');
        $('.edit-save-error').remove();
        $( '.reminder-summary .reminders .all-reminders' ).sortable('disable');
        $('.tag').autocomplete({source: []});
        function editError(message) {
            $('.all-reminders').sortable('enable');
            $('<div class="edit-save-error error-notice is-active" role="alert"></div>')
                .text(message).insertAfter('.done-editing').filter(':visible').first().get(0)?.scrollIntoView();
        }
        var save = [];
        $( '.reminder-summary .reminder').each(function() {
            if(!$(this).hasClass('to-be-removed')) {
                var public = $(this).find('.public-val').is(':checked');
                save.push($.extend(notificationPreferences($(this)), {
                    draft: changedEvent($(this)),
                    token: $(this).attr('data-token'),
                    id : $(this).attr('data-id'),
                    tag : $(this).find('.tag').val(),
                    note : $(this).find('.note').text(),
                    public : public
                }));
            }
        });
        $.ajax({
            url: site_js.ajax_url,
            type: 'post',
            data: {
                action: 'update_reminder_categories',
                nonce: $('#fogbrain_nonce').val(),
                count: save.length,
                version: $('.all-reminders').attr('data-version'),
                allow_duplicate: allowDuplicate === true ? 1 : 0,
                save: save
            },
            dataType: 'json',
            complete: function () { $('.done-editing').removeAttr('aria-busy'); },
            error: function () { editError('Could not save changes. Refresh and try again.'); },
            success: function(response) {
                if (response?.duplicate) {
                    if (window.confirm('This event and date already exist. Save the duplicate?')) {
                        setTimeout(function() { $('.done-editing').first().trigger('click',[true]); },0);
                    } else $('.all-reminders').sortable('enable');
                    return;
                }
                if (!response || !response.reminders) {
                    editError(response && response.message || 'Could not save changes.');
                    return;
                }
                showUndo(response.undo);
                $('.reminders').html(response.reminders);
                $( '.reminder-summary' ).removeClass('is-editing');
                $( '.reminders .reminder').each(function() {
                    $(this).addClass('showing-reminder');
                });
                $( '.reminder-summary .reminders .note').attr('contenteditable',false);
                if(!$('.reminders .reminder').length) {
                    $('.noreminders').show();
                    $('.edit-reminders').hide();
                } else {
                    checkForEmptyDetails();
                }
                //process_gpt_reminders
                
            }
        });
    });

    $(document).on('click','.reminder .delete',function() {
        $(this).parent().toggleClass('to-be-removed');
    });


    function suggestCategory() {
        updateWeekly($('#reminder-form'));
        var text = $('#prompt').val() + ' ' + ($('#reminder-review').prop('hidden') ? '' : $('#review-phrase').val());
        var match = Object.entries(site_js.categories).find(function(pair) {
            return new RegExp('\\b(' + pair[1] + ')\\b','i').test(text);
        });
        $('.category-hint').prop('hidden', !match || !!$('#tag').val()).text(match ? 'Use category · ' + match[0] : '').data('tag',match?.[0]);
    }
    $(document).on('input','#prompt,#review-phrase,#tag',suggestCategory);
    $('.category-hint').on('click',function() {
        $('#tag').val($(this).data('tag')).trigger('input');
    });

    $('.manual-mode').on('click',function() {
        if ($(this).attr('aria-pressed') === 'true') {
            $('#prompt').val($('#review-phrase').val());
            resetReminderReview();
            return;
        }
        $(this).attr('aria-pressed','true').text('Use natural language');
        $('#review-phrase').val($('#prompt').val());
        $('#review-start,#review-end').val('');
        setReviewBirthday('');
        $('#review-annual').prop('checked',false).trigger('change');
        $('#prompt').prop('hidden',true);
        $('#reminder-review').prop('hidden',false).find('[role=status]').text('Manual entry · No AI request');
        $('#reminder-form :submit').val('Save Reminder');
        $('#review-phrase').trigger('input').trigger('focus');
    });

    function resetReminderReview() {
        $('.manual-mode').attr('aria-pressed','false').text('Enter manually');
        $('#prompt').prop('hidden',false);
        $('#reminder-review').prop('hidden', true);
        suggestCategory();
        $('#reminder-form :submit').val('Add Reminder');
    }
    $(document).on('input', '#prompt', resetReminderReview);

    $(document).on('submit','#reminder-form',function(e) {
        e.preventDefault();
        var form = $(this);
        if (form.hasClass('is-loading')) return;
        form.find('.error-notice').remove();
        function showError(message) {
            $('<div class="error-notice is-active" role="alert"></div>').text(message).prependTo(form);
        }
        var prompt = ($('#prompt').prop('hidden') ? $('#review-phrase') : $('#prompt')).val().trim();
        var note = $('#note').val();
        var tag = $('#tag').val();
        var public = $("#public").is(':checked');
        if(prompt == '') {
            showError('Please provide a reminder.');
        } else {
            var review = $('#reminder-review').prop('hidden') ? null : $.extend(birthdayValues(form), {
                phrase: $('#review-phrase').val(),
                start: $('#review-start').val(),
                end: $('#review-end:enabled').val() || '',
                annual: $('#review-annual').is(':checked') ? 1 : 0
            });
            form.addClass('is-loading');
            $('#prompt').prop('readonly', true);
            $.ajax({
                url: site_js.ajax_url,
                method: 'POST',
                dataType: 'json', // <-- let jQuery parse JSON for you
                data: $.extend(notificationPreferences(form), {
                    action: 'add_gpt_reminder',
                    nonce: $('#fogbrain_nonce').val(),
                    review: review,
                    allow_duplicate: form.data('duplicate') === true ? 1 : 0,
                    prompt: prompt,
                    note: note,
                    public: public,
                    tag: tag
                }),
                success: function (response) {
                    if (response?.duplicate && window.confirm('This event and date already exist. Add another copy?')) {
                        setTimeout(function() {
                            form.data('duplicate',true).trigger('submit').removeData('duplicate');
                        },0);
                        return;
                    }
                    if (response && response.preview) {
                        var draft = response.preview;
                        $('#review-phrase').val(draft.phrase);
                        $('#review-start').val(draft.start);
                        $('#review-end').val(draft.end);
                        setReviewBirthday(draft.subject);
                        $('#review-annual').prop('checked', !!draft.annual).trigger('change');
                        $('#reminder-review').prop('hidden', false).find('[role=status]').text(draft.notice || 'Check the event and dates before saving.');
                        form.find(':submit').val('Save Reminder');
                        suggestCategory();
                        $('#review-phrase').trigger('input').trigger('focus');
                        return;
                    }
                    if (!response || response.error !== 0 || !response.reminders) {
                        showError((response && response.message) || 'Could not confirm the save. Refresh before retrying.');
                        return;
                    }

                    $('.reminder-form').removeClass('is-active');
                    $('#add-reminder').text('Add Reminder');
                    $('.edit-reminders').show();
                    $('#prompt').val('');
                    $('#note').val('');
                    $('#tag').val('');
                    $('#public').prop('checked', false);
                    $('.noreminders').hide();
                    form.find('.email-options input').prop('checked', false);
                    resetReminderReview();
                    $('#reminder-search').val('');
                    $('#undo-reminders,#search-result').empty();
                    $('.reminders').html(response.reminders).find('.reminder').addClass('showing-reminder');
                    checkForEmptyDetails();
                },
                timeout: 35000,
                error: function (xhr, status) {
                    var message = xhr.responseJSON && xhr.responseJSON.message;
                    if (!message && status === 'timeout') message = 'The request timed out. Refresh before retrying.';
                    if (!message && !xhr.status) message = 'Connection lost. Check your connection and refresh before retrying.';
                    showError(message || 'Could not confirm the save (HTTP ' + xhr.status + '). Refresh before retrying.');
                },
                complete: function () {
                    $('#prompt').prop('readonly', false);
                    form.removeClass('is-loading');
                }
            });

        }
       
    });

    $(document).on('click','.tag.placeholder',function() {
        $(this).find('input').val('');
    });


    function filterReminders() {
        var tag = $('.tag-btn.is-active').attr('data-tag') || 'All';
        var query = ($('#reminder-search').val() || '').toLowerCase().trim();
        var matches = 0;
        $('.all-reminders .reminder[data-id]').each(function() {
            var row = $(this);
            var category = row.attr('data-tag');
            var text = row.find('.phrase,.note,.detail-date').map(function(){ return $(this).text(); }).get().join(' ') + ' ' + category;
            var inGroup = tag === 'All' || (tag === 'Upcoming' ? row.attr('data-upcoming') === 'true' : tag === category);
            var visible = inGroup && text.toLowerCase().includes(query);
            row.toggleClass('hidden-reminder',!visible).toggleClass('showing-reminder',visible);
            if (visible) matches++;
        });
        $('#search-result').text(query && !matches ? 'No matching reminders.' : '');
    }
    $(document).on('input','#reminder-search',filterReminders);
    $(document).on('click','.tag-btn', function() {
        if ($('.reminder-summary').hasClass('is-editing')) return;
        $('.tag-btn').removeClass('is-active');
        $(this).addClass('is-active');
        filterReminders();
    });

    var availableTags = [
        "Accomplishments",
        "Birthdays",
        "Children",
        "Friends & Family",
        "Fun Facts",
        "Hobbies",
        "Misc",
        "Pets",
        "Sobriety",
        "Special Events",
        "Travel",
        "Work",
        "None"
      ];
    //Add exams to cpt
    //var categorySelect = $('.tag');
    $('body').on('click', '.tag', function () {
        if ($(this).hasClass('ui-autocomplete-input')) {
            $(this).autocomplete('destroy')
        }
        $(this).autocomplete({
            source: availableTags,
            minLength: 0,
            position: {
                my: "left+0 top-3",
            },
            classes: {
                "ui-autocomplete": 'existing-reminder-select',
            },
            select: function(event, ui) {
                // Clear the input field
                $(this).val(ui.item.value).trigger('change');
                if ($(this).hasClass('ui-autocomplete-input')) {
                    $(this).autocomplete('destroy')
                }
                return false;
            }
        });
        $(this).val('');
        $(this).autocomplete('search', $(this).val())
    }).on('focus', '.tag', function () {
        if ($(this).hasClass('ui-autocomplete-input')) {
            $(this).autocomplete('destroy')
        }
        $(this).autocomplete({
            source: availableTags,
            minLength: 0,
            position: {
                my: "left+0 top-3",
            },
            classes: {
                "ui-autocomplete": 'existing-reminder-select',
            },
            select: function(event, ui) {
                // Clear the input field
                $(this).val(ui.item.value).trigger('change');
                if ($(this).hasClass('ui-autocomplete-input')) {
                    $(this).autocomplete('destroy')
                }
                return false;
            }
        });
        $(this).val('');
        $(this).autocomplete('search', $(this).val())
    });
    
    $('body').on('click', '#tag', function () {
        if ($(this).hasClass('ui-autocomplete-input')) {
            $(this).autocomplete('destroy')
        }
        $(this).autocomplete({
            source: availableTags,
            minLength: 0,
            classes: {
                "ui-autocomplete": 'add-reminder-select',
            },
            position: {
                my: "left+0 top-10",
            },
            select: function(event, ui) {
                // Clear the input field
                $(this).val(ui.item.value).trigger('change');
                if ($(this).hasClass('ui-autocomplete-input')) {
                    $(this).autocomplete('destroy')
                }
                return false;
            }
        });
        $(this).val('');
        $(this).autocomplete('search', $(this).val())
    }).on('focus', '#tag', function () {
        if ($(this).hasClass('ui-autocomplete-input')) {
            $(this).autocomplete('destroy')
        }
        $(this).autocomplete({
            source: availableTags,
            minLength: 0,
            classes: {
                "ui-autocomplete": 'add-reminder-select',
            },
            position: {
                my: "left+0 top-10",
            },
            select: function(event, ui) {
                // Clear the input field
                $(this).val(ui.item.value).trigger('change');
                if ($(this).hasClass('ui-autocomplete-input')) {
                    $(this).autocomplete('destroy')
                }
                return false;
            }
        });
        $(this).val('');
        $(this).autocomplete('search', $(this).val())
    });

    $('.accordion__item .accordion__title').on('click',function() {
        $(this).parent().toggleClass('is-open').toggleClass('is-closed');
    });

    $(document).on('click','#delete-my-account',function(e) {
        e.preventDefault();
        $('#delete-my-account').hide();
        $.ajax({
            url: site_js.ajax_url,
            type: 'post',
            data: {
                nonce: site_js.profile_nonce,
                'action': 'delete_account_email'
            }, success: function( data ) {
                $('#delete-request-confirmation').html('We&rsquo;re sorry to see you go! Please check your email for the confirmation link.')
            }
        });
    });

    if($('.reminders').length) {
        var timer = 0;
        $('.reminders').find('.reminder').each(function() {
            var $this = $(this);
            setTimeout(function() {
                $this.addClass('showing-reminder');
            }, timer);
            timer += 100;
            
        });
    }

    $('#reminder-form .feather-info').on('click',function() {
        $(this).toggleClass('is-active');
        $('.reminder-support').toggleClass('is-active');
    });

    $(document).on('change','#reminder-sort',function() {
        var val = $(this).val();
        
        if(val == 'custom') {
            $('.all-reminders .reminder').each(function() {
                $(this).css('grid-row','');
            });
        } else if(val == 'month-asc' || val == 'month-desc') {
            var months = [];
            var extra = [];
            $('.all-reminders .reminder').each(function() {
                if($(this).find('.phrase').attr('data-month') != '') {
                    months.push({
                        id : $(this).attr('data-id'),
                        month : $(this).find('.phrase').attr('data-month')
                    });
                } else {
                    extra.push({
                        id : $(this).attr('data-id'),
                    });
                }
            });
            months.sort(function(a,b) {
                return a.month - b.month;
            });
            if(val == 'month-desc') {
                months.reverse();
            }
            var cont = 0;
            for (i = 0; i < months.length; ++i) {
                $('.reminder[data-id="'+ months[i].id+'"]').css('grid-row',i);
                cont = i;
            }
            for (i = 0; i < extra.length; ++i) {
                cont++;
                $('.reminder[data-id="'+ months[i].id+'"]').css('grid-row',cont);
            }
        } else if(val == 'year-asc' || val == 'year-desc') {
            var years = [];
            var extra = [];
            $('.all-reminders .reminder').each(function() {
                if($(this).find('.phrase').attr('data-year') != '') {
                    years.push({
                        id : $(this).attr('data-id'),
                        year : $(this).find('.phrase').attr('data-year')
                    });
                } else {
                    extra.push({
                        id : $(this).attr('data-id'),
                    });
                }
            });
            years.sort(function(a,b) {
                return a.year - b.year;
            });
            if(val == 'year-desc') {
                years.reverse();
            }
            var cont = 0;
            for (i = 0; i < years.length; ++i) {
                $('.reminder[data-id="'+ years[i].id+'"]').css('grid-row',i);
                cont = i;
            }
            for (i = 0; i < extra.length; ++i) {
                cont++;
                $('.reminder[data-id="'+ years[i].id+'"]').css('grid-row',cont);
                
            }
        } 
    })

})(jQuery); // Fully reference jQuery after this point.