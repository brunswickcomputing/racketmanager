if (typeof window !== 'undefined') {
  // Mock window.ajax_var to avoid console noise
  global.window.ajax_var = {
      url: '/wp-admin/admin-ajax.php',
      ajax_nonce: 'test-nonce'
  };
}

// Mock document.title if not available
if (typeof document !== 'undefined') {
  document.title = 'Test Title';
}
