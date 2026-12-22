// The app's own window: a WKWebView on the local server (doc/macos-app-plan.md, phase 4).
//
// - Loads only http://127.0.0.1:<port>; every other link opens in the default browser.
// - Downloads (Export backup) go through a save panel.
// - The app's only window: closing it quits the app (main.swift).
// - No bridge between the page and the app: the page can't call any native code.

import AppKit
import WebKit

final class MainWindow: NSObject, WKNavigationDelegate, WKUIDelegate, WKDownloadDelegate {
    private let home: URL
    private let window: NSWindow
    private let webView: WKWebView
    private var titleObservation: NSKeyValueObservation?
    private(set) var serverReady = false

    init(home: URL) {
        self.home = home

        let configuration = WKWebViewConfiguration()
        configuration.websiteDataStore = .default() // keeps the session and the theme cookie
        configuration.applicationNameForUserAgent = "MoneyMate"
        webView = WKWebView(frame: .zero, configuration: configuration)
        webView.allowsBackForwardNavigationGestures = true
        webView.allowsMagnification = true

        window = NSWindow(contentRect: NSRect(x: 0, y: 0, width: 1320, height: 860),
                          styleMask: [.titled, .closable, .miniaturizable, .resizable],
                          backing: .buffered, defer: false)
        window.title = "MoneyMate"
        window.minSize = NSSize(width: 1000, height: 640)
        window.isReleasedWhenClosed = false
        window.tabbingMode = .disallowed
        window.contentView = webView
        window.center()
        window.setFrameAutosaveName("MoneyMate Main Window") // remembers size and position

        super.init()
        webView.navigationDelegate = self
        webView.uiDelegate = self
        titleObservation = webView.observe(\.title) { [weak self] view, _ in
            guard let self else { return }
            let title = view.title ?? ""
            self.window.title = title.isEmpty ? "MoneyMate" : title
        }
        showStatus("Starting MoneyMate…")
    }

    // MARK: Showing

    func show() {
        if window.isMiniaturized { window.deminiaturize(nil) }
        window.makeKeyAndOrderFront(nil)
        NSApp.activate(ignoringOtherApps: true)
    }

    /// The server answers (again, after a restart): load the app.
    func serverDidStart() {
        serverReady = true
        webView.load(URLRequest(url: home))
    }

    func serverDidStop() {
        serverReady = false
        showStatus("The server isn't running. Server → Restart Server starts it again.")
    }

    @objc func reload(_ sender: Any?) {
        if serverReady && !isLocal(webView.url) { webView.load(URLRequest(url: home)) } else { webView.reload() }
    }

    @objc func goBack(_ sender: Any?) { webView.goBack() }
    @objc func goForward(_ sender: Any?) { webView.goForward() }
    @objc func actualSize(_ sender: Any?) { webView.pageZoom = 1 }
    @objc func zoomIn(_ sender: Any?) { webView.pageZoom = min(webView.pageZoom + 0.1, 2) }
    @objc func zoomOut(_ sender: Any?) { webView.pageZoom = max(webView.pageZoom - 0.1, 0.5) }

    /// A plain page in the window while the app itself can't be shown
    func showStatus(_ text: String) {
        let escaped = text.replacingOccurrences(of: "&", with: "&amp;").replacingOccurrences(of: "<", with: "&lt;")
        webView.loadHTMLString("""
            <!DOCTYPE html><meta charset="utf-8"><title>MoneyMate</title>
            <style>
              :root { color-scheme: dark light; }
              body { margin: 0; height: 100vh; display: flex; align-items: center; justify-content: center;
                     font: 14px -apple-system, sans-serif; background: rgb(14 15 18); color: rgb(139 145 156); }
              @media (prefers-color-scheme: light) { body { background: #f6f7f9; color: #5b616b; } }
            </style>
            <p>\(escaped)</p>
            """, baseURL: nil)
    }

    // MARK: Navigation: only the local server inside the window

    private func isLocal(_ url: URL?) -> Bool {
        guard let url, url.scheme == "http", let host = url.host else { return false }
        return (host == "127.0.0.1" || host == "localhost") && url.port == home.port
    }

    func webView(_ webView: WKWebView, decidePolicyFor action: WKNavigationAction,
                 decisionHandler: @escaping (WKNavigationActionPolicy) -> Void) {
        guard let url = action.request.url else { return decisionHandler(.cancel) }
        if isLocal(url) {
            return decisionHandler(action.shouldPerformDownload ? .download : .allow)
        }
        if url.scheme == "about" || url.scheme == "blob" || url.scheme == "data" {
            return decisionHandler(.allow)
        }
        if action.navigationType == .linkActivated || action.targetFrame?.isMainFrame != false {
            NSWorkspace.shared.open(url) // another website: the default browser
        }
        decisionHandler(.cancel)
    }

    func webView(_ webView: WKWebView, decidePolicyFor response: WKNavigationResponse,
                 decisionHandler: @escaping (WKNavigationResponsePolicy) -> Void) {
        let disposition = (response.response as? HTTPURLResponse)?.value(forHTTPHeaderField: "Content-Disposition") ?? ""
        decisionHandler(disposition.lowercased().hasPrefix("attachment") || !response.canShowMIMEType ? .download : .allow)
    }

    /// target="_blank": local pages in this window, everything else in the browser
    func webView(_ webView: WKWebView, createWebViewWith configuration: WKWebViewConfiguration,
                 for action: WKNavigationAction, windowFeatures: WKWindowFeatures) -> WKWebView? {
        if let url = action.request.url {
            if isLocal(url) { webView.load(action.request) } else { NSWorkspace.shared.open(url) }
        }
        return nil
    }

    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
        let code = (error as NSError).code
        // -999: cancelled (a newer load), 102: the response became a download
        if code == NSURLErrorCancelled || code == 102 { return }
        showStatus("MoneyMate couldn't load the page: \(error.localizedDescription)")
    }

    func webViewWebContentProcessDidTerminate(_ webView: WKWebView) {
        webView.reload()
    }

    // MARK: JavaScript dialogs (fallback of confirm_dialog.js)

    func webView(_ webView: WKWebView, runJavaScriptAlertPanelWithMessage message: String,
                 initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping () -> Void) {
        let alert = NSAlert()
        alert.messageText = message
        alert.beginSheetModal(for: window) { _ in completionHandler() }
    }

    func webView(_ webView: WKWebView, runJavaScriptConfirmPanelWithMessage message: String,
                 initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping (Bool) -> Void) {
        let alert = NSAlert()
        alert.messageText = message
        alert.addButton(withTitle: "OK")
        alert.addButton(withTitle: "Cancel")
        alert.beginSheetModal(for: window) { completionHandler($0 == .alertFirstButtonReturn) }
    }

    // MARK: Downloads

    func webView(_ webView: WKWebView, navigationResponse: WKNavigationResponse, didBecome download: WKDownload) {
        download.delegate = self
    }

    func webView(_ webView: WKWebView, navigationAction: WKNavigationAction, didBecome download: WKDownload) {
        download.delegate = self
    }

    func download(_ download: WKDownload, decideDestinationUsing response: URLResponse,
                  suggestedFilename: String, completionHandler: @escaping (URL?) -> Void) {
        let panel = NSSavePanel()
        panel.nameFieldStringValue = suggestedFilename
        panel.directoryURL = FileManager.default.urls(for: .downloadsDirectory, in: .userDomainMask).first
        panel.beginSheetModal(for: window) { result in
            guard result == .OK, let url = panel.url else { return completionHandler(nil) }
            try? FileManager.default.removeItem(at: url) // the panel already asked about replacing it
            completionHandler(url)
        }
    }

    func download(_ download: WKDownload, didFailWithError error: Error, resumeData: Data?) {
        let alert = NSAlert()
        alert.alertStyle = .warning
        alert.messageText = "The download failed"
        alert.informativeText = error.localizedDescription
        alert.beginSheetModal(for: window)
    }
}

/// App icon: a euro sign on the accent colour, written as PNG by `MoneyMate --render-icon <file>`
/// (bin/build-macos-app turns it into AppIcon.icns).
func renderIcon(to path: String) -> Bool {
    let size = 1024
    guard let bitmap = NSBitmapImageRep(bitmapDataPlanes: nil, pixelsWide: size, pixelsHigh: size, bitsPerSample: 8,
                                        samplesPerPixel: 4, hasAlpha: true, isPlanar: false,
                                        colorSpaceName: .deviceRGB, bytesPerRow: 0, bitsPerPixel: 0) else { return false }
    NSGraphicsContext.saveGraphicsState()
    NSGraphicsContext.current = NSGraphicsContext(bitmapImageRep: bitmap)

    // macOS icon grid: 824 pt body inside 1024, corner radius about 185
    let body = NSRect(x: 100, y: 100, width: 824, height: 824)
    let shape = NSBezierPath(roundedRect: body, xRadius: 185, yRadius: 185)
    NSGradient(starting: NSColor(srgbRed: 96 / 255, green: 158 / 255, blue: 1, alpha: 1),
               ending: NSColor(srgbRed: 37 / 255, green: 99 / 255, blue: 235 / 255, alpha: 1))?.draw(in: shape, angle: -90)

    let config = NSImage.SymbolConfiguration(pointSize: 470, weight: .semibold)
        .applying(NSImage.SymbolConfiguration(paletteColors: [.white]))
    if let symbol = NSImage(systemSymbolName: "eurosign", accessibilityDescription: nil)?.withSymbolConfiguration(config) {
        let s = symbol.size
        symbol.draw(in: NSRect(x: body.midX - s.width / 2, y: body.midY - s.height / 2, width: s.width, height: s.height))
    }

    NSGraphicsContext.restoreGraphicsState()
    guard let png = bitmap.representation(using: .png, properties: [:]) else { return false }
    return (try? png.write(to: URL(fileURLWithPath: path))) != nil
}
