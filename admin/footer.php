</main>
</div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const bell = document.getElementById('notifBell');
        const dropdown = document.getElementById('notifDropdown');

        // Toggle notification dropdown
        if (bell && dropdown) {
            bell.addEventListener('click', function(e) {
                e.stopPropagation();
                dropdown.classList.toggle('hidden');
            });

            // Close dropdown when clicking outside
            document.addEventListener('click', function(e) {
                if (!dropdown.contains(e.target) && !bell.contains(e.target)) {
                    dropdown.classList.add('hidden');
                }
            });
        }

        // Function to update badge count
        function updateBadge(change) {
            const badge = bell.querySelector('span');
            if (badge) {
                let count = parseInt(badge.textContent) || 0;
                count = Math.max(0, count + change);
                if (count > 0) {
                    badge.textContent = count;
                } else {
                    badge.remove();
                }
            }

            const notifHeader = dropdown.querySelector('.text-green-100');
            if (notifHeader) {
                let match = notifHeader.textContent.match(/\d+/);
                if (match) {
                    let count = Math.max(0, parseInt(match[0]) + change);
                    notifHeader.textContent = `You have ${count} unread Notifications`;
                }
            }
        }

        // Handle individual notification clicks
        document.querySelectorAll('.notif-link').forEach(function(el) {
            el.addEventListener('click', function(e) {
                e.preventDefault();
                const notifId = this.getAttribute('data-notif-id');
                const link = this.getAttribute('data-link');

                fetch('mark_notification_read.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: 'notification_id=' + encodeURIComponent(notifId)
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            el.remove();
                            updateBadge(-1);

                            const remainingNotifs = dropdown.querySelectorAll('.notif-link');
                            if (remainingNotifs.length === 0) {
                                const notifContainer = dropdown.querySelector('.max-h-80');
                                if (notifContainer) {
                                    notifContainer.innerHTML = '<div class="px-5 py-6 text-center text-gray-400 text-sm">No new notifications</div>';
                                }
                            }

                            if (link && link !== '#') {
                                setTimeout(() => {
                                    window.location.href = link;
                                }, 100);
                            }
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                    });
            });
        });

        // Handle Mark All Read button
        const markAllBtn = document.getElementById('markAllReadBtn');
        if (markAllBtn) {
            markAllBtn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();

                fetch('mark_all_notifications_read.php', {
                        method: 'POST'
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            window.location.reload();
                        } else {
                            alert('Failed to mark all notifications as read');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Failed to mark all notifications as read');
                    });
            });
        }

        // Toggle Documents Submenu
        const documentsToggle = document.getElementById('documentsToggle');
        const documentsSubmenu = document.getElementById('documentsSubmenu');
        if (documentsToggle) {
            const chevronIcon = documentsToggle.querySelector('.chevron-icon');
            documentsToggle.addEventListener('click', function() {
                documentsSubmenu.classList.toggle('active');
                if (chevronIcon) {
                    chevronIcon.classList.toggle('rotated');
                }
            });
        }

        // Toggle Profile Dropdown
        const profileButton = document.getElementById('profileButton');
        const profileDropdown = document.getElementById('profileDropdown');
        if (profileButton) {
            profileButton.addEventListener('click', function(e) {
                e.stopPropagation();
                profileDropdown.classList.toggle('active');
            });

            document.addEventListener('click', function(e) {
                if (!profileButton.contains(e.target) && !profileDropdown.contains(e.target)) {
                    profileDropdown.classList.remove('active');
                }
            });
        }
    });

    // Logout confirmation
    function confirmLogout(event) {
        event.preventDefault();

        Swal.fire({
            title: 'Are you sure?',
            text: "You will be logged out of your account",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#6b7280',
            confirmButtonText: 'Yes, log out',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Logging out...',
                    text: 'Please wait',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                fetch('logout.php', {
                        method: 'POST'
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                title: 'Logged Out!',
                                text: 'You have been successfully logged out',
                                icon: 'success',
                                confirmButtonColor: '#16a34a',
                                timer: 1500,
                                showConfirmButton: false
                            }).then(() => {
                                window.location.href = '../index.php';
                            });
                        }
                    })
                    .catch(error => {
                        Swal.fire({
                            title: 'Error!',
                            text: 'An error occurred while logging out',
                            icon: 'error',
                            confirmButtonColor: '#dc2626'
                        });
                    });
            }
        });
    }
</script>

</body>

</html>