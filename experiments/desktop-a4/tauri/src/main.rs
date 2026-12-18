#![cfg_attr(not(debug_assertions), windows_subsystem = "windows")]

fn main() {
    let started = std::time::Instant::now();
    tauri::Builder::default()
        .on_page_load(move |_, payload| {
            if matches!(payload.event(), tauri::webview::PageLoadEvent::Finished) {
                let _ = std::fs::write(concat!(env!("CARGO_MANIFEST_DIR"), "/../../../.runtime/a4/tauri-load.private.json"), format!("{{\"load_ms\":{}}}", started.elapsed().as_millis()));
            }
        })
        .setup(|app| {
            tauri::WebviewWindowBuilder::new(app, "main", tauri::WebviewUrl::External("http://127.0.0.1:5204/ingresar".parse()?))
                .title("NEXORA POS · laboratorio sintético Tauri")
                .inner_size(1366.0, 900.0)
                .visible(std::env::var("NEXORA_A4_SHOW").ok().as_deref() == Some("1"))
                .data_directory(std::path::PathBuf::from(concat!(env!("CARGO_MANIFEST_DIR"), "/../../../.runtime/a4/tauri-profile")))
                .on_navigation(|url| url.origin().ascii_serialization() == "http://127.0.0.1:5204")
                .on_new_window(|_, _| tauri::webview::NewWindowResponse::Deny)
                .build()?;
            Ok(())
        })
        .run(tauri::generate_context!())
        .expect("A4 isolated window failed");
}
