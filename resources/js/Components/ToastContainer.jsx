import Toast from "./Toast";

// Accepte `removeToast` ET `onRemoveToast` : les deux noms coexistent dans le projet.
// Le wrapper ignore les clics (pointer-events-none) pour ne pas bloquer la page,
// chaque toast les réactive (pointer-events-auto) pour que le bouton X fonctionne.
const ToastContainer = ({ toasts = [], removeToast, onRemoveToast }) => {
    const handleClose = removeToast || onRemoveToast || (() => {});

    return (
        <div className="fixed top-6 right-6 z-[9999] pointer-events-none space-y-3">
            {toasts.map((toast) => (
                <div key={toast.id} className="pointer-events-auto">
                    <Toast
                        id={toast.id}
                        message={toast.message}
                        type={toast.type}
                        duration={toast.duration}
                        onClose={handleClose}
                        action={toast.action}
                    />
                </div>
            ))}
        </div>
    );
};

export default ToastContainer;
