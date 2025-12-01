jQuery(document).ready(function($) {
    'use strict';
    
    // Submit via Enter key should behave like Analyze button
    $('#rollback-form').on('submit', function(e) {
        e.preventDefault();
        $('#analyze-btn').trigger('click');
    });
    
    // Update next ID when target ID changes
    $('#target_id').on('input', function() {
        const targetId = parseInt($(this).val());
        if (targetId > 0) {
            $('#next_id').text(targetId + 1);
        } else {
            $('#next_id').text('-');
        }
    });
    
    // Check next number button
    $('#check-next-btn').on('click', function(e) {
        e.preventDefault();
        
        const $btn = $(this);
        const originalText = $btn.html();
        
        $btn.prop('disabled', true).html('<span class="spinner is-active"></span> Checking...');
        
        $.ajax({
            url: wcIdRollback.ajaxurl,
            type: 'POST',
            data: {
                action: 'wc_id_rollback_check_next',
                nonce: wcIdRollback.nonce
            },
            success: function(response) {
                if (response.success) {
                    displayNextNumberResults(response.data);
                } else {
                    alert('Error: ' + response.data);
                }
            },
            error: function(xhr, status, error) {
                alert('AJAX Error: ' + error);
            },
            complete: function() {
                $btn.prop('disabled', false).html(originalText);
            }
        });
    });
    
    // Analyze button
    $('#analyze-btn').on('click', function(e) {
        e.preventDefault();
        
        const targetId = parseInt($('#target_id').val());
        
        if (!targetId || targetId < 1) {
            alert('Please enter a valid target ID');
            return;
        }
        
        const $btn = $(this);
        const originalText = $btn.html();
        
        $btn.prop('disabled', true).html('<span class="spinner is-active"></span> Analyzing...');
        $('#analysis-results').hide();
        $('#execution-results').hide();
        $('#execute-btn').prop('disabled', true);
        
        $.ajax({
            url: wcIdRollback.ajaxurl,
            type: 'POST',
            data: {
                action: 'wc_id_rollback_analyze',
                nonce: wcIdRollback.nonce,
                target_id: targetId
            },
            success: function(response) {
                if (response.success) {
                    displayAnalysis(response.data);
                    $('#execute-btn').prop('disabled', false);
                } else {
                    alert('Error: ' + response.data);
                }
            },
            error: function(xhr, status, error) {
                alert('AJAX Error: ' + error);
            },
            complete: function() {
                $btn.prop('disabled', false).html(originalText);
            }
        });
    });
    
    // Execute button
    $('#execute-btn').on('click', function(e) {
        e.preventDefault();
        
        const targetId = parseInt($('#target_id').val());
        
        if (!targetId || targetId < 1) {
            alert('Please enter a valid target ID');
            return;
        }
        
        // Confirmation dialog
        const confirmMsg = 'WARNING: This will permanently delete data from your database.\n\n' +
                          'Have you created a backup?\n\n' +
                          'This action cannot be undone!\n\n' +
                          'Type "ROLLBACK" to confirm:';
        
        const confirmation = prompt(confirmMsg);
        
        if (confirmation !== 'ROLLBACK') {
            alert('Rollback cancelled. You must type "ROLLBACK" exactly to proceed.');
            return;
        }
        
        const $btn = $(this);
        const originalText = $btn.html();
        
        showLoadingOverlay('Executing Rollback', 'Please wait, this may take a moment...');
        
        $btn.prop('disabled', true);
        $('#analyze-btn').prop('disabled', true);
        
        $.ajax({
            url: wcIdRollback.ajaxurl,
            type: 'POST',
            data: {
                action: 'wc_id_rollback_execute',
                nonce: wcIdRollback.nonce,
                target_id: targetId
            },
            success: function(response) {
                if (response.success) {
                    displayExecutionResults(response.data);
                } else {
                    alert('Error: ' + response.data);
                }
            },
            error: function(xhr, status, error) {
                alert('AJAX Error: ' + error);
            },
            complete: function() {
                hideLoadingOverlay();
                $btn.prop('disabled', false).html(originalText);
                $('#analyze-btn').prop('disabled', false);
                
                // Reload page after 3 seconds
                setTimeout(function() {
                    location.reload();
                }, 3000);
            }
        });
    });
    
    // Backup button
    $('#backup-btn').on('click', function(e) {
        e.preventDefault();
        
        const $btn = $(this);
        $btn.prop('disabled', true);
        $('#backup-progress').show();
        
        $.ajax({
            url: wcIdRollback.ajaxurl,
            type: 'POST',
            data: {
                action: 'wc_id_rollback_backup',
                nonce: wcIdRollback.nonce
            },
            success: function(response) {
                if (response.success) {
                    alert('Backup created successfully: ' + response.data.filename);
                    addBackupToList(response.data);
                } else {
                    alert('Error: ' + response.data);
                }
            },
            error: function(xhr, status, error) {
                alert('AJAX Error: ' + error);
            },
            complete: function() {
                $btn.prop('disabled', false);
                $('#backup-progress').hide();
            }
        });
    });
    
    // Restore backup
    $(document).on('click', '.restore-backup', function(e) {
        e.preventDefault();
        
        const filename = $(this).data('file');
        
        const confirmMsg = 'WARNING: This will restore your database from a backup.\n\n' +
                          'This will overwrite your current database!\n\n' +
                          'Type "RESTORE" to confirm:';
        
        const confirmation = prompt(confirmMsg);
        
        if (confirmation !== 'RESTORE') {
            alert('Restore cancelled. You must type "RESTORE" exactly to proceed.');
            return;
        }
        
        showLoadingOverlay('Restoring Database', 'Please wait, this may take several minutes...');
        
        $.ajax({
            url: wcIdRollback.ajaxurl,
            type: 'POST',
            data: {
                action: 'wc_id_rollback_restore',
                nonce: wcIdRollback.nonce,
                filename: filename
            },
            success: function(response) {
                if (response.success) {
                    alert('Database restored successfully! The page will now reload.');
                    location.reload();
                } else {
                    alert('Error: ' + response.data);
                    hideLoadingOverlay();
                }
            },
            error: function(xhr, status, error) {
                alert('AJAX Error: ' + error);
                hideLoadingOverlay();
            }
        });
    });
    
    // Download backup
    $(document).on('click', '.download-backup', function(e) {
        e.preventDefault();
        
        const filename = $(this).data('file');
        const url = wcIdRollback.ajaxurl + '?action=wc_id_rollback_download&nonce=' + wcIdRollback.nonce + '&filename=' + encodeURIComponent(filename);
        
        window.location.href = url;
    });
    
    // Delete backup
    $(document).on('click', '.delete-backup', function(e) {
        e.preventDefault();
        
        if (!confirm('Are you sure you want to delete this backup?')) {
            return;
        }
        
        const filename = $(this).data('file');
        const $row = $(this).closest('tr');
        
        $.ajax({
            url: wcIdRollback.ajaxurl,
            type: 'POST',
            data: {
                action: 'wc_id_rollback_delete_backup',
                nonce: wcIdRollback.nonce,
                filename: filename
            },
            success: function(response) {
                if (response.success) {
                    $row.fadeOut(300, function() {
                        $(this).remove();
                        
                        // Show no backups message if table is empty
                        if ($('#backups-list tr').length === 0) {
                            $('#backups-list').closest('table').replaceWith('<p class="no-backups">No backups found.</p>');
                        }
                    });
                } else {
                    alert('Error: ' + response.data);
                }
            },
            error: function(xhr, status, error) {
                alert('AJAX Error: ' + error);
            }
        });
    });
    
    // Display next number results
    function displayNextNumberResults(data) {
        let html = '<h4>Next Available Numbers</h4>';
        
        html += '<div class="next-id-display">';
        html += '<span class="next-id-label">Next Post/Order ID:</span>';
        html += '<span class="next-id-value">' + data.next_auto_increment + '</span>';
        html += '</div>';
        
        html += '<div class="next-id-display">';
        html += '<span class="next-id-label">Current Max Post ID:</span>';
        html += '<span class="next-id-value">' + data.max_post_id + '</span>';
        html += '</div>';
        
        if (data.max_order_id) {
            html += '<div class="next-id-display">';
            html += '<span class="next-id-label">Current Max Order ID:</span>';
            html += '<span class="next-id-value">' + data.max_order_id + '</span>';
            html += '</div>';
        }
        
        // Check if there are gaps
        if (data.gaps && data.gaps.length > 0) {
            html += '<div class="gaps-warning">';
            html += '<strong>⚠️ Gaps Detected in ID Sequence</strong>';
            html += '<p style="margin: 5px 0; font-size: 13px;">There are missing IDs in your sequence. These gaps may be filled first when creating new items:</p>';
            html += '<ul class="gaps-list">';
            
            data.gaps.forEach(function(gap) {
                if (gap.gap_end) {
                    html += '<li>Gap from ID ' + gap.gap_start + ' to ' + gap.gap_end + '</li>';
                } else {
                    html += '<li>Gap starting at ID ' + gap.gap_start + '</li>';
                }
            });
            
            html += '</ul>';
            html += '</div>';
        }
        
        $('#next-number-results').html(html).slideDown();
    }
    
    // Display analysis results
    function displayAnalysis(data) {
        let html = '<div class="analysis-summary">';
        html += '<h4>Impact Summary</h4>';
        html += '<p><strong>Target ID:</strong> ' + data.target_id + '</p>';
        html += '<p><strong>Next Sequential ID:</strong> ' + data.next_id + '</p>';
        html += '<p><strong>Total Posts to Delete:</strong> ' + data.total_posts + '</p>';
        html += '</div>';
        
        if (data.total_posts > 0) {
            html += '<h4>Posts to be Deleted by Type</h4>';
            html += '<table class="analysis-table">';
            html += '<thead><tr><th>Post Type</th><th>Count</th></tr></thead>';
            html += '<tbody>';
            
            for (let postType in data.posts_breakdown) {
                html += '<tr>';
                html += '<td>' + escapeHtml(postType) + '</td>';
                html += '<td>' + data.posts_breakdown[postType] + '</td>';
                html += '</tr>';
            }
            
            html += '</tbody></table>';
        }
        
        if (data.orders && data.orders.length > 0) {
            html += '<h4>Orders to be Deleted (' + data.orders.length + ')</h4>';
            html += '<div class="orders-list">';
            
            data.orders.forEach(function(order) {
                const statusClass = order.post_status.replace('wc-', '');
                html += '<div class="order-item">';
                html += '<div><span class="order-id">#' + order.ID + '</span> - <span class="order-date">' + order.post_date + '</span></div>';
                html += '<span class="order-status ' + statusClass + '">' + escapeHtml(order.post_status) + '</span>';
                html += '</div>';
            });
            
            html += '</div>';
        }
        
        html += '<div class="analysis-warning">';
        html += '<h4>⚠️ Additional Data to be Deleted</h4>';
        html += '<ul>';
        html += '<li><strong>Post Meta:</strong> ' + data.postmeta_count + ' entries</li>';
        html += '<li><strong>Term Relationships:</strong> ' + data.term_relationships_count + ' entries</li>';
        html += '<li><strong>Comments:</strong> ' + data.comments_count + ' entries</li>';
        html += '</ul>';
        html += '</div>';
        
        $('#analysis-content').html(html);
        $('#analysis-results').slideDown();
        
        // Scroll to results
        $('html, body').animate({
            scrollTop: $('#analysis-results').offset().top - 100
        }, 500);
    }
    
    // Display execution results
    function displayExecutionResults(data) {
        let html = '<div class="analysis-success">';
        html += '<h4>✅ Rollback Completed Successfully</h4>';
        html += '<p><strong>Next Sequential ID:</strong> ' + data.next_id + '</p>';
        html += '<ul>';
        html += '<li><strong>Posts Deleted:</strong> ' + data.posts_deleted + '</li>';
        html += '<li><strong>Post Meta Deleted:</strong> ' + data.postmeta_deleted + '</li>';
        html += '<li><strong>Term Relationships Deleted:</strong> ' + data.term_relationships_deleted + '</li>';
        html += '<li><strong>Comments Deleted:</strong> ' + data.comments_deleted + '</li>';
        html += '</ul>';
        html += '<p>The page will reload in 3 seconds...</p>';
        html += '</div>';
        
        $('#execution-content').html(html);
        $('#execution-results').slideDown();
        
        // Scroll to results
        $('html, body').animate({
            scrollTop: $('#execution-results').offset().top - 100
        }, 500);
    }
    
    // Add backup to list
    function addBackupToList(backup) {
        // Check if no backups message exists
        if ($('.no-backups').length > 0) {
            $('.no-backups').replaceWith(
                '<table class="wp-list-table widefat fixed striped">' +
                '<thead><tr><th>Date</th><th>Size</th><th>Actions</th></tr></thead>' +
                '<tbody id="backups-list"></tbody>' +
                '</table>'
            );
        }
        
        const row = '<tr data-backup="' + escapeHtml(backup.filename) + '">' +
                   '<td>' + escapeHtml(backup.date) + '</td>' +
                   '<td>' + escapeHtml(backup.size) + '</td>' +
                   '<td>' +
                   '<button class="button button-small restore-backup" data-file="' + escapeHtml(backup.filename) + '">' +
                   '<span class="dashicons dashicons-backup"></span> Restore' +
                   '</button> ' +
                   '<button class="button button-small download-backup" data-file="' + escapeHtml(backup.filename) + '">' +
                   '<span class="dashicons dashicons-download"></span> Download' +
                   '</button> ' +
                   '<button class="button button-small button-link-delete delete-backup" data-file="' + escapeHtml(backup.filename) + '">' +
                   '<span class="dashicons dashicons-trash"></span> Delete' +
                   '</button>' +
                   '</td>' +
                   '</tr>';
        
        $('#backups-list').prepend(row);
    }
    
    // Loading overlay
    function showLoadingOverlay(title, message) {
        const overlay = '<div class="loading-overlay">' +
                       '<div class="loading-content">' +
                       '<div class="spinner is-active"></div>' +
                       '<h3>' + escapeHtml(title) + '</h3>' +
                       '<p>' + escapeHtml(message) + '</p>' +
                       '</div>' +
                       '</div>';
        
        $('body').append(overlay);
    }
    
    function hideLoadingOverlay() {
        $('.loading-overlay').remove();
    }
    
    // Escape HTML
    function escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return String(text).replace(/[&<>"']/g, function(m) { return map[m]; });
    }
});
