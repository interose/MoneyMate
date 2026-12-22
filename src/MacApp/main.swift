// MoneyMate Mac app (doc/macos-app-plan.md, phase 4). Built by bin/build-macos-app with swiftc,
// no Xcode project. Not PHP: Symfony only loads *.php from src/, bin/build-app leaves this folder out.
//
// A normal Dock app with one window (MainWindow.swift). On launch it opens the window, starts the
// server (Resources/app/bin/moneymate-start through bin/moneymate-keychain run, with
// Contents/MacOS/frankenphp) and loads the app when it answers. Closing the window quits the app,
// and quitting stops the server.
//
// For tests, the environment can override: MONEYMATE_DATA_DIR, MONEYMATE_KEYCHAIN_SERVICE,
// MONEYMATE_PORT, MONEYMATE_NO_WINDOW=1 (no window; quit with SIGTERM).

import AppKit
import ServiceManagement

final class AppDelegate: NSObject, NSApplicationDelegate, NSMenuItemValidation {
    private let env = ProcessInfo.processInfo.environment
    private lazy var port = env["MONEYMATE_PORT"] ?? "8180"
    private lazy var url = URL(string: "http://127.0.0.1:\(port)/")!
    private lazy var dataDir = URL(fileURLWithPath: env["MONEYMATE_DATA_DIR"]
        ?? FileManager.default.urls(for: .applicationSupportDirectory, in: .userDomainMask)[0]
            .appendingPathComponent("MoneyMate").path)
    private lazy var logDir = dataDir.appendingPathComponent("log")
    private lazy var appDir = Bundle.main.resourceURL!.appendingPathComponent("app")
    private lazy var frankenphp = Bundle.main.bundleURL.appendingPathComponent("Contents/MacOS/frankenphp")

    private var mainWindow: MainWindow!
    private let browserItem = NSMenuItem(title: "Open in Browser", action: #selector(openInBrowser), keyEquivalent: "b")
    private let productNameItem = NSMenuItem(title: "Enter FinTS Registration…", action: #selector(askProductName), keyEquivalent: "")
    private let loginItem = NSMenuItem(title: "Open at Login", action: #selector(toggleLogin), keyEquivalent: "")
    private static let showNotification = Notification.Name("local.moneymate.app.show")

    private var server: Process?
    private var readyTimer: Timer?
    private var restarting = false
    private var quitting = false
    private var signalSources: [DispatchSourceSignal] = []

    func applicationDidFinishLaunching(_ notification: Notification) {
        // one MoneyMate at a time: a second start brings the first one's window to the front
        let others = NSRunningApplication.runningApplications(withBundleIdentifier: Bundle.main.bundleIdentifier ?? "")
            .filter { $0 != NSRunningApplication.current }
        if !others.isEmpty {
            DistributedNotificationCenter.default().postNotificationName(Self.showNotification, object: nil,
                                                                         userInfo: nil, deliverImmediately: true)
            NSApp.terminate(nil)
            return
        }
        DistributedNotificationCenter.default().addObserver(self, selector: #selector(showWindow),
                                                            name: Self.showNotification, object: nil)

        // SIGTERM/SIGINT (kill, logout scripts) quit properly, so the server doesn't stay behind
        for sig in [SIGTERM, SIGINT] {
            signal(sig, SIG_IGN)
            let source = DispatchSource.makeSignalSource(signal: sig, queue: .main)
            source.setEventHandler { NSApp.terminate(nil) }
            source.resume()
            signalSources.append(source)
        }

        mainWindow = MainWindow(home: url)
        NSApp.mainMenu = buildMainMenu()
        if env["MONEYMATE_NO_WINDOW"] != "1" { showWindow() }
        // after the window is on screen: the Keychain checks in start() block the main thread briefly
        DispatchQueue.main.async { self.start() }
    }

    /// One window: closing it quits the app (and stops the server)
    func applicationShouldTerminateAfterLastWindowClosed(_ sender: NSApplication) -> Bool {
        true
    }

    /// Dock or Finder click while running (e.g. the window is minimized)
    func applicationShouldHandleReopen(_ sender: NSApplication, hasVisibleWindows flag: Bool) -> Bool {
        showWindow()
        return false
    }

    // MARK: Menu

    private func buildMainMenu() -> NSMenu {
        func menu(_ title: String, _ items: [NSMenuItem]) -> NSMenuItem {
            let item = NSMenuItem(title: title, action: nil, keyEquivalent: "")
            let submenu = NSMenu(title: title)
            items.forEach(submenu.addItem)
            item.submenu = submenu
            return item
        }
        func item(_ title: String, _ action: Selector?, _ key: String = "", _ modifiers: NSEvent.ModifierFlags = .command,
                  target: AnyObject? = nil) -> NSMenuItem {
            let item = NSMenuItem(title: title, action: action, keyEquivalent: key)
            item.keyEquivalentModifierMask = modifiers
            item.target = target
            return item
        }
        for own in [browserItem, productNameItem, loginItem] { own.target = self }
        browserItem.keyEquivalentModifierMask = [.command, .shift]
        let window: MainWindow = mainWindow

        let main = NSMenu()
        main.addItem(menu("MoneyMate", [
            item("About MoneyMate", #selector(NSApplication.orderFrontStandardAboutPanel(_:))),
            .separator(),
            loginItem,
            .separator(),
            item("Hide MoneyMate", #selector(NSApplication.hide(_:)), "h"),
            item("Hide Others", #selector(NSApplication.hideOtherApplications(_:)), "h", [.command, .option]),
            item("Show All", #selector(NSApplication.unhideAllApplications(_:))),
            .separator(),
            item("Quit MoneyMate", #selector(NSApplication.terminate(_:)), "q"),
        ]))
        main.addItem(menu("Edit", [
            item("Undo", Selector(("undo:")), "z"),
            item("Redo", Selector(("redo:")), "z", [.command, .shift]),
            .separator(),
            item("Cut", #selector(NSText.cut(_:)), "x"),
            item("Copy", #selector(NSText.copy(_:)), "c"),
            item("Paste", #selector(NSText.paste(_:)), "v"),
            item("Select All", #selector(NSText.selectAll(_:)), "a"),
        ]))
        main.addItem(menu("View", [
            item("Reload", #selector(MainWindow.reload(_:)), "r", target: window),
            item("Back", #selector(MainWindow.goBack(_:)), "[", target: window),
            item("Forward", #selector(MainWindow.goForward(_:)), "]", target: window),
            .separator(),
            item("Actual Size", #selector(MainWindow.actualSize(_:)), "0", target: window),
            item("Zoom In", #selector(MainWindow.zoomIn(_:)), "+", target: window),
            item("Zoom Out", #selector(MainWindow.zoomOut(_:)), "-", target: window),
            .separator(),
            item("Enter Full Screen", #selector(NSWindow.toggleFullScreen(_:)), "f", [.command, .control]),
        ]))
        main.addItem(menu("Server", [
            browserItem,
            .separator(),
            item("Restart Server", #selector(restart), target: self),
            item("Show Logs", #selector(showLogs), target: self),
            item("Show Data Folder", #selector(showDataFolder), target: self),
            productNameItem,
        ]))
        let windowMenu = menu("Window", [
            item("Minimize", #selector(NSWindow.performMiniaturize(_:)), "m"),
            item("Zoom", #selector(NSWindow.performZoom(_:))),
            .separator(),
            item("Close", #selector(NSWindow.performClose(_:)), "w"),
        ])
        main.addItem(windowMenu)
        NSApp.windowsMenu = windowMenu.submenu

        productNameItem.isHidden = true
        return main
    }

    func validateMenuItem(_ menuItem: NSMenuItem) -> Bool {
        if menuItem === browserItem { return mainWindow.serverReady }
        if menuItem === loginItem { menuItem.state = SMAppService.mainApp.status == .enabled ? .on : .off }
        return true
    }

    /// A start that went wrong: a message in the window and a dialog.
    private func fail(_ text: String) {
        mainWindow.showStatus(text)
        if quitting || restarting { return }
        NSApp.activate(ignoringOtherApps: true)
        let alert = NSAlert()
        alert.alertStyle = .warning
        alert.messageText = "MoneyMate couldn't start"
        alert.informativeText = text + "\n\nThe details are in launcher.log in the logs folder. Server → Restart Server tries again."
        alert.addButton(withTitle: "Show Logs")
        alert.addButton(withTitle: "OK")
        if alert.runModal() == .alertFirstButtonReturn { showLogs() }
    }

    // MARK: Server

    private func start() {
        guard server == nil else { return }
        restarting = false
        mainWindow.showStatus("Starting MoneyMate…")

        do {
            try FileManager.default.createDirectory(at: logDir, withIntermediateDirectories: true,
                                                    attributes: [.posixPermissions: 0o700])
            try? FileManager.default.setAttributes([.posixPermissions: 0o700], ofItemAtPath: dataDir.path)
        } catch {
            fail("Can't create the data folder.")
            return
        }

        // first start: create APP_SECRET and the encryption key (keeps existing ones)
        guard keychain(["init"]).status == 0 else {
            fail("The Keychain entries couldn't be read or created.")
            return
        }
        guard keychain(["status"]).output.contains("PRODUCT_NAME: stored") else {
            productNameItem.isHidden = false
            mainWindow.showStatus("The FinTS registration is missing: Server → Enter FinTS Registration…")
            askProductName()
            return
        }
        productNameItem.isHidden = true

        let process = Process()
        process.executableURL = URL(fileURLWithPath: "/bin/bash")
        process.arguments = [appDir.appendingPathComponent("bin/moneymate-keychain").path, "run",
                             appDir.appendingPathComponent("bin/moneymate-start").path]
        process.environment = scriptEnvironment()
        if let log = launcherLog() {
            process.standardOutput = log
            process.standardError = log
        }
        process.terminationHandler = { [weak self] proc in
            DispatchQueue.main.async { self?.serverEnded(proc) }
        }

        do {
            try process.run()
        } catch {
            fail("The server couldn't be launched.")
            return
        }
        server = process
        waitUntilReady()
    }

    private func waitUntilReady() {
        var attempts = 0
        readyTimer?.invalidate()
        readyTimer = Timer.scheduledTimer(withTimeInterval: 0.5, repeats: true) { [weak self] timer in
            guard let self else { return timer.invalidate() }
            attempts += 1
            if self.server == nil || attempts > 240 {
                timer.invalidate()
                if self.server != nil { self.fail("The server doesn't answer.") }
                return
            }
            var request = URLRequest(url: self.url, timeoutInterval: 1)
            request.httpMethod = "HEAD"
            URLSession.shared.dataTask(with: request) { _, response, _ in
                guard response is HTTPURLResponse else { return }
                DispatchQueue.main.async {
                    guard self.readyTimer === timer, timer.isValid else { return }
                    timer.invalidate()
                    self.mainWindow.serverDidStart()
                }
            }.resume()
        }
    }

    private func serverEnded(_ process: Process) {
        guard process === server else { return }
        server = nil
        readyTimer?.invalidate()
        if quitting { return }
        mainWindow.serverDidStop()
        fail("The server stopped (exit code \(process.terminationStatus)).")
    }

    private func stopServer(then done: @escaping () -> Void) {
        guard let process = server, process.isRunning else { return done() }
        process.terminate() // SIGTERM: FrankenPHP shuts down gracefully
        DispatchQueue.global().async {
            let deadline = Date().addingTimeInterval(5)
            while process.isRunning && Date() < deadline { usleep(100_000) }
            if process.isRunning { kill(process.processIdentifier, SIGKILL) }
            DispatchQueue.main.async { done() }
        }
    }

    // MARK: Scripts

    private func scriptEnvironment() -> [String: String] {
        var result = [
            "PATH": "/usr/bin:/bin:/usr/sbin:/sbin",
            "HOME": NSHomeDirectory(),
            "LANG": "en_US.UTF-8",
            "FRANKENPHP": frankenphp.path,
            "MONEYMATE_DATA_DIR": dataDir.path,
            "MONEYMATE_PORT": port,
        ]
        for name in ["TMPDIR", "USER", "MONEYMATE_KEYCHAIN_SERVICE"] {
            if let value = env[name] { result[name] = value }
        }
        return result
    }

    /// Runs bin/moneymate-keychain; its output goes to the launcher log as well (never values:
    /// the script prints only names and states)
    @discardableResult
    private func keychain(_ arguments: [String], input: String? = nil) -> (status: Int32, output: String) {
        let process = Process()
        process.executableURL = URL(fileURLWithPath: "/bin/bash")
        process.arguments = [appDir.appendingPathComponent("bin/moneymate-keychain").path] + arguments
        process.environment = scriptEnvironment()
        let output = Pipe()
        process.standardOutput = output
        process.standardError = output
        let stdin = Pipe()
        process.standardInput = stdin
        do { try process.run() } catch { return (-1, "") }
        if let input { stdin.fileHandleForWriting.write(Data((input + "\n").utf8)) }
        try? stdin.fileHandleForWriting.close()
        let data = output.fileHandleForReading.readDataToEndOfFile()
        process.waitUntilExit()
        let text = String(decoding: data, as: UTF8.self)
        launcherLog()?.write(Data(("keychain \(arguments.first ?? ""): " + text).utf8))
        return (process.terminationStatus, text)
    }

    private func launcherLog() -> FileHandle? {
        let file = logDir.appendingPathComponent("launcher.log")
        if !FileManager.default.fileExists(atPath: file.path) {
            FileManager.default.createFile(atPath: file.path, contents: nil, attributes: [.posixPermissions: 0o600])
        }
        let handle = try? FileHandle(forWritingTo: file)
        handle?.seekToEndOfFile()
        return handle
    }

    // MARK: Actions

    @objc private func showWindow() {
        mainWindow.show()
    }

    @objc private func openInBrowser() {
        NSWorkspace.shared.open(url)
    }

    @objc private func restart() {
        restarting = true
        mainWindow.serverDidStop()
        stopServer { self.start() }
    }

    @objc private func showLogs() {
        NSWorkspace.shared.open(logDir)
    }

    @objc private func showDataFolder() {
        NSWorkspace.shared.open(dataDir)
    }

    @objc private func askProductName() {
        NSApp.activate(ignoringOtherApps: true)
        let alert = NSAlert()
        alert.messageText = "FinTS registration"
        alert.informativeText = "MoneyMate needs your FinTS product registration number (PRODUCT_NAME) to talk to your bank. It is stored in the Keychain."
        let field = NSSecureTextField(frame: NSRect(x: 0, y: 0, width: 280, height: 24))
        alert.accessoryView = field
        alert.addButton(withTitle: "Save")
        alert.addButton(withTitle: "Cancel")
        alert.window.initialFirstResponder = field
        guard alert.runModal() == .alertFirstButtonReturn else { return }

        let value = field.stringValue.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !value.isEmpty, keychain(["set", "PRODUCT_NAME"], input: value).status == 0 else {
            mainWindow.showStatus("The FinTS registration couldn't be stored. Server → Enter FinTS Registration… tries again.")
            return
        }
        start()
    }

    @objc private func toggleLogin() {
        let service = SMAppService.mainApp
        do {
            if service.status == .enabled { try service.unregister() } else { try service.register() }
        } catch {
            let alert = NSAlert()
            alert.messageText = "Couldn’t change “Open at Login”"
            alert.informativeText = error.localizedDescription
            alert.runModal()
        }
    }

    func applicationShouldTerminate(_ sender: NSApplication) -> NSApplication.TerminateReply {
        guard let process = server, process.isRunning else { return .terminateNow }
        quitting = true
        readyTimer?.invalidate()

        // Wait here instead of .terminateLater: while macOS waits for that reply, blocks sent to
        // the main queue don't run, so quitting hung. At most 5 s, then SIGKILL.
        let exited = DispatchSemaphore(value: 0)
        DispatchQueue.global().async {
            process.waitUntilExit()
            exited.signal()
        }
        process.terminate() // SIGTERM: FrankenPHP shuts down gracefully
        if exited.wait(timeout: .now() + 5) == .timedOut {
            kill(process.processIdentifier, SIGKILL)
            _ = exited.wait(timeout: .now() + 1)
        }
        return .terminateNow
    }
}

// bin/build-macos-app: MoneyMate --render-icon <file.png>
if CommandLine.arguments.count == 3 && CommandLine.arguments[1] == "--render-icon" {
    exit(renderIcon(to: CommandLine.arguments[2]) ? 0 : 1)
}

let app = NSApplication.shared
let delegate = AppDelegate()
app.delegate = delegate
app.setActivationPolicy(.regular)
app.run()
